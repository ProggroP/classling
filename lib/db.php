<?php
// SQLite-Datenbank: Lehrkräfte, Klassen, Teilnehmende, Anmeldeversuche.
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/i18n.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    if (!is_dir(KURS_DATEN)) {
        mkdir(KURS_DATEN, 0770, true);
    }
    $pdo = new PDO('sqlite:' . KURS_DATEN . DIRECTORY_SEPARATOR . 'classling.sqlite', null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    schema_anlegen($pdo);
    return $pdo;
}

function schema_anlegen(PDO $pdo): void
{
    $pdo->exec(<<<SQL
        CREATE TABLE IF NOT EXISTS lehrer (
            id            INTEGER PRIMARY KEY,
            name          TEXT NOT NULL,
            benutzername  TEXT NOT NULL UNIQUE COLLATE NOCASE,
            kennung       TEXT NOT NULL UNIQUE,
            passwort_hash TEXT NOT NULL,
            angelegt      TEXT NOT NULL DEFAULT (datetime('now'))
        );
        CREATE TABLE IF NOT EXISTS klasse (
            id               INTEGER PRIMARY KEY,
            lehrer_id        INTEGER NOT NULL REFERENCES lehrer(id) ON DELETE CASCADE,
            name             TEXT NOT NULL,
            code             TEXT NOT NULL UNIQUE,
            aktiv            INTEGER NOT NULL DEFAULT 1,
            selbst_beitreten INTEGER NOT NULL DEFAULT 0,
            angelegt         TEXT NOT NULL DEFAULT (datetime('now'))
        );
        CREATE TABLE IF NOT EXISTS teilnehmer (
            id        INTEGER PRIMARY KEY,
            klasse_id INTEGER NOT NULL REFERENCES klasse(id) ON DELETE CASCADE,
            spitzname TEXT NOT NULL,
            kennung   TEXT NOT NULL UNIQUE,
            angelegt  TEXT NOT NULL DEFAULT (datetime('now')),
            zuletzt   TEXT,
            UNIQUE (klasse_id, spitzname COLLATE NOCASE)
        );
        CREATE TABLE IF NOT EXISTS anmeldeversuch (
            ip   TEXT NOT NULL,
            zeit INTEGER NOT NULL
        );
        CREATE INDEX IF NOT EXISTS anmeldeversuch_ip ON anmeldeversuch (ip, zeit);
        SQL);
    // Spätere Spalten: bestehende Datenbanken nachrüsten.
    $spalten = array_column($pdo->query('PRAGMA table_info(klasse)')->fetchAll(), 'name');
    if (!in_array('sprache', $spalten, true)) {
        $pdo->exec("ALTER TABLE klasse ADD COLUMN sprache TEXT NOT NULL DEFAULT 'en'");
    }
}

/*
 * Fehlversuche begrenzen, je Schlüssel in 10 Minuten. Im Kursraum gehen alle über eine IP ins Netz,
 * eine reine IP-Sperre würde nach ein paar Vertippern den ganzen Raum aussperren. Deshalb:
 * - Kursleitung: je IP und Benutzername 10 (Passwort raten),
 * - Teilnehmende mit gültigem Klassencode: je IP und Klasse 40 (Spitzname vertippt, harmlos),
 * - Teilnehmende mit unbekanntem Code: je IP 20 (Codes raten).
 * Die Spalte heißt aus alten Zeiten "ip", sie hält den ganzen Schlüssel.
 */
const KURS_SPERR_SEKUNDEN = 600;

function sperr_schluessel(string $art, string $wert = ''): string
{
    return client_ip() . '|' . $art . '|' . strtolower($wert);
}

/**
 * Adressbereiche von Cloudflare (https://www.cloudflare.com/ips/, Stand 12/2026). kark.org läuft über den
 * Cloudflare-Proxy: REMOTE_ADDR ist dann eine Cloudflare-Adresse, die echte steht in CF-Connecting-IP.
 */
const CLOUDFLARE_NETZE = [
    '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
    '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
    '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
    '2a06:98c0::/29', '2c0f:f248::/32',
];

function im_netz(string $ip, string $netz): bool
{
    [$basis, $laenge] = explode('/', $netz);
    $a = @inet_pton($ip);
    $b = @inet_pton($basis);
    if ($a === false || $b === false || strlen($a) !== strlen($b)) {
        return false;
    }
    $bytes = intdiv((int) $laenge, 8);
    $rest = (int) $laenge % 8;
    if (substr($a, 0, $bytes) !== substr($b, 0, $bytes)) {
        return false;
    }
    if ($rest === 0) {
        return true;
    }
    $maske = (0xFF << (8 - $rest)) & 0xFF;
    return (ord($a[$bytes]) & $maske) === (ord($b[$bytes]) & $maske);
}

/** Adresse des Browsers. CF-Connecting-IP zählt nur, wenn die Anfrage wirklich von Cloudflare kommt. */
function client_ip(): string
{
    $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $cf = (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '');
    if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP)) {
        foreach (CLOUDFLARE_NETZE as $netz) {
            if (im_netz($remote, $netz)) {
                return $cf;
            }
        }
    }
    return $remote;
}

function zu_viele_versuche(string $schluessel, int $grenze): bool
{
    db()->prepare('DELETE FROM anmeldeversuch WHERE zeit < ?')->execute([time() - KURS_SPERR_SEKUNDEN]);
    $stmt = db()->prepare('SELECT COUNT(*) FROM anmeldeversuch WHERE ip = ?');
    $stmt->execute([$schluessel]);
    return (int) $stmt->fetchColumn() >= $grenze;
}

function fehlversuch_merken(string $schluessel): void
{
    db()->prepare('INSERT INTO anmeldeversuch (ip, zeit) VALUES (?, ?)')->execute([$schluessel, time()]);
}

/** Klassencode: 6 Zeichen ohne verwechselbare (0/O, 1/I/L). */
function neuer_klassencode(): string
{
    $zeichen = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    do {
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= $zeichen[random_int(0, strlen($zeichen) - 1)];
        }
        $stmt = db()->prepare('SELECT 1 FROM klasse WHERE code = ?');
        $stmt->execute([$code]);
    } while ($stmt->fetchColumn());
    return $code;
}

/** Klassencode aus einer Eingabe: Großbuchstaben, ohne Leer- und Bindestriche. */
function code_normalisieren(string $eingabe): string
{
    return strtoupper(preg_replace('/[\s-]+/', '', $eingabe) ?? '');
}

/**
 * Teil einer Kennung aus einem Namen: Umlaute umschreiben, dann nur a-z0-9 und Bindestrich.
 * layerling würde Umlaute sonst zu "__" machen (store.php: user_folder_name).
 */
function kennung_teil(string $name): string
{
    $s = strtr(trim($name), [
        'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'ae', 'Ö' => 'oe', 'Ü' => 'ue', 'ß' => 'ss',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'É' => 'e', 'á' => 'a', 'à' => 'a', 'â' => 'a',
        'ï' => 'i', 'î' => 'i', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'ú' => 'u', 'ç' => 'c', 'ñ' => 'n',
        'ø' => 'o', 'å' => 'a', 'æ' => 'ae', 'ł' => 'l', 'š' => 's', 'ž' => 'z', 'č' => 'c',
    ]);
    $s = strtolower($s);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    return trim($s, '-');
}

/** Anzahl der Zeichen eines UTF-8-Textes, ohne mbstring (fehlt in manchen PHP-Installationen). */
function zeichen(string $text): int
{
    return (int) preg_match_all('/./su', $text);
}

/** Spitzname prüfen: 2–24 Zeichen, Buchstaben, Ziffern, Leerzeichen, Punkt, Bindestrich. Gibt Fehlertext oder null. */
function spitzname_problem(string $spitzname): ?string
{
    $len = zeichen($spitzname);
    if ($len < 2 || $len > 24) {
        return t('nickname.length');
    }
    if (!preg_match('/^[\p{L}\p{N} .\-]+$/u', $spitzname) || kennung_teil($spitzname) === '') {
        return t('nickname.chars');
    }
    return null;
}

/**
 * Spitzname ändern. Der Ordner hängt an der Kennung, nicht am Namen: alle Entwürfe bleiben, wo sie sind.
 * Gibt einen Fehlertext zurück oder null.
 */
function spitzname_aendern(int $teilnehmerId, int $klasseId, string $neu): ?string
{
    $problem = spitzname_problem($neu);
    if ($problem !== null) {
        return $problem;
    }
    $stmt = db()->prepare('SELECT 1 FROM teilnehmer WHERE klasse_id = ? AND spitzname = ? COLLATE NOCASE AND id <> ?');
    $stmt->execute([$klasseId, $neu, $teilnehmerId]);
    if ($stmt->fetchColumn()) {
        return t('nickname.taken', ['name' => $neu]);
    }
    db()->prepare('UPDATE teilnehmer SET spitzname = ? WHERE id = ? AND klasse_id = ?')->execute([$neu, $teilnehmerId, $klasseId]);
    return null;
}

/** Spitzname wie eingegeben, Leerraum zusammengefasst. */
function spitzname_bereinigen(string $roh): string
{
    return trim(preg_replace('/\s+/u', ' ', $roh) ?? '');
}

function teilnehmer_anlegen(int $klasseId, string $code, string $spitzname): array
{
    $basis = strtolower($code) . '-' . kennung_teil($spitzname);
    $kennung = $basis;
    $n = 2;
    while (true) {
        $stmt = db()->prepare('SELECT 1 FROM teilnehmer WHERE kennung = ?');
        $stmt->execute([$kennung]);
        if (!$stmt->fetchColumn()) {
            break;
        }
        $kennung = $basis . '-' . $n++;
    }
    db()->prepare('INSERT INTO teilnehmer (klasse_id, spitzname, kennung) VALUES (?, ?, ?)')
        ->execute([$klasseId, $spitzname, $kennung]);
    // Wer neu dazukommt, bekommt gleich die Startentwürfe der Klasse.
    require_once __DIR__ . '/designs.php';
    vorlagen_geben($klasseId, $kennung);
    return ['id' => (int) db()->lastInsertId(), 'spitzname' => $spitzname, 'kennung' => $kennung];
}
