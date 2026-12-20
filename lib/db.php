<?php
// SQLite database: teachers, classes, participants, login attempts, class dates and releases.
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
    ordner_umbenennen($pdo);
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
        CREATE TABLE IF NOT EXISTS termin (
            id        INTEGER PRIMARY KEY,
            klasse_id INTEGER NOT NULL REFERENCES klasse(id) ON DELETE CASCADE,
            datum     TEXT NOT NULL,
            beginn    TEXT NOT NULL,
            ende      TEXT
        );
        CREATE INDEX IF NOT EXISTS termin_klasse ON termin (klasse_id, datum, beginn);
        CREATE TABLE IF NOT EXISTS freigabe (
            klasse_id INTEGER NOT NULL REFERENCES klasse(id) ON DELETE CASCADE,
            art       TEXT NOT NULL,
            datei     TEXT NOT NULL,
            termin_id INTEGER NOT NULL REFERENCES termin(id) ON DELETE CASCADE,
            PRIMARY KEY (klasse_id, art, datei)
        );
        SQL);
    // Columns added later: upgrade existing databases.
    $spalten = array_column($pdo->query('PRAGMA table_info(klasse)')->fetchAll(), 'name');
    if (!in_array('sprache', $spalten, true)) {
        $pdo->exec("ALTER TABLE klasse ADD COLUMN sprache TEXT NOT NULL DEFAULT 'en'");
    }
    if (!in_array('editor_modus', $spalten, true)) {
        // Editor profile of the class (lib/profil.php): '' = as the browser chose, 'simple' or 'full'; extra = JSON.
        $pdo->exec("ALTER TABLE klasse ADD COLUMN editor_modus TEXT NOT NULL DEFAULT ''");
        $pdo->exec("ALTER TABLE klasse ADD COLUMN editor_extra TEXT NOT NULL DEFAULT ''");
    }
}

/*
 * Limit failed attempts, per key within 10 minutes. In a classroom everyone goes online through one IP,
 * so a plain IP lock would shut out the whole room after a few typos. Therefore:
 * - teachers: 10 per IP and user name (password guessing),
 * - participants with a valid class code: 40 per IP and class (mistyped nickname, harmless),
 * - participants with an unknown code: 20 per IP (code guessing).
 * For historical reasons the column is called "ip"; it holds the whole key.
 */
const KURS_SPERR_SEKUNDEN = 600;

function sperr_schluessel(string $art, string $wert = ''): string
{
    return client_ip() . '|' . $art . '|' . strtolower($wert);
}

/**
 * Cloudflare's address ranges (https://www.cloudflare.com/ips/, as of 12/2026). Behind the Cloudflare proxy,
 * REMOTE_ADDR is a Cloudflare address and the real one is in CF-Connecting-IP.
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

/** The browser's address. CF-Connecting-IP counts only when the request really comes from Cloudflare. */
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

/** Class code: 6 characters, none that are easily confused (0/O, 1/I/L). */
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

/** Class code from user input: upper case, without spaces and hyphens. */
function code_normalisieren(string $eingabe): string
{
    return strtoupper(preg_replace('/[\s-]+/', '', $eingabe) ?? '');
}

/**
 * Part of a folder name (kennung) from a name: transliterate accents and umlauts, then only a-z0-9 and hyphen.
 * Otherwise layerling would turn umlauts into "__" (store.php: user_folder_name).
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

/** Number of characters of a UTF-8 text, without mbstring (missing in some PHP installations). */
function zeichen(string $text): int
{
    return (int) preg_match_all('/./su', $text);
}

/** Checks a nickname: 2–24 characters, letters, digits, space, dot, hyphen. Returns an error text or null. */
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
 * Changes a nickname; the folder is renamed with it, designs included. Returns an error text or null.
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
    // The folder follows the new name; the designs move with it.
    kennungen_auffrischen($klasseId, $teilnehmerId);
    return null;
}

/** Nickname as typed, with runs of white space collapsed. */
function spitzname_bereinigen(string $roh): string
{
    return trim(preg_replace('/\s+/u', ' ', $roh) ?? '');
}

/**
 * Folder name (kennung) of a participant: shortened class name plus nickname, e.g. "2027-03-vhs-fruehjahr-anna".
 * layerling lists the folders by name, so the participants of one class stand together. Renaming the class or
 * the nickname renames the folder too (kennungen_auffrischen).
 */
function teilnehmer_kennung(string $klassenName, string $spitzname, ?int $ausser = null): string
{
    // At most 30 characters, cut after a whole word ("2027-03-vhs-fruehjahr", not "...-fruehjahr-ei").
    $klasse = kennung_teil($klassenName);
    if (strlen($klasse) > 30) {
        $kurz = substr($klasse, 0, 31);
        $klasse = strrpos($kurz, '-') > 0 ? substr($kurz, 0, (int) strrpos($kurz, '-')) : substr($klasse, 0, 30);
    }
    $klasse = trim($klasse, '-');
    $basis = ($klasse === '' ? 'class' : $klasse) . '-' . kennung_teil($spitzname);
    $kennung = $basis;
    $n = 2;
    $frei = static function (string $k) use ($ausser): bool {
        $stmt = db()->prepare('SELECT 1 FROM teilnehmer WHERE kennung = ? AND id IS NOT ?');
        $stmt->execute([$k, $ausser]);
        return !$stmt->fetchColumn() && !is_dir(KURS_ENTWUERFE . DIRECTORY_SEPARATOR . '.users' . DIRECTORY_SEPARATOR . $k);
    };
    while (!$frei($kennung)) {
        $kennung = $basis . '-' . $n++;
    }
    return $kennung;
}

/** Folder name of a teacher. */
function lehrer_kennung(string $benutzername): string
{
    return 'teacher-' . kennung_teil($benutzername);
}

function teilnehmer_anlegen(int $klasseId, string $code, string $spitzname): array
{
    $stmt = db()->prepare('SELECT name FROM klasse WHERE id = ?');
    $stmt->execute([$klasseId]);
    $kennung = teilnehmer_kennung((string) $stmt->fetchColumn(), $spitzname);
    db()->prepare('INSERT INTO teilnehmer (klasse_id, spitzname, kennung) VALUES (?, ?, ?)')
        ->execute([$klasseId, $spitzname, $kennung]);
    // Newcomers get the class's starter designs right away.
    require_once __DIR__ . '/designs.php';
    vorlagen_geben($klasseId, $kennung);
    return ['id' => (int) db()->lastInsertId(), 'spitzname' => $spitzname, 'kennung' => $kennung];
}

/**
 * Moves a user folder in data/designs/.users from one name to another. True when the row may take the new
 * name: the folder was moved, or there was none yet (it is created on the first save). False when a folder
 * of the new name exists already or the move failed; the row then keeps its old name and nothing is lost.
 */
function ordner_umziehen(string $alt, string $neu): bool
{
    if ($alt === $neu) {
        return false;
    }
    $users = KURS_ENTWUERFE . DIRECTORY_SEPARATOR . '.users' . DIRECTORY_SEPARATOR;
    if (!is_dir($users . $alt)) {
        return !file_exists($users . $neu);
    }
    return !file_exists($users . $neu) && @rename($users . $alt, $users . $neu);
}

/**
 * Gives the participants of a class (or one of them) the folder name that matches their current class name and
 * nickname. layerling asks store.php for the folder on every request, so an open editor saves into the new
 * folder from then on.
 */
function kennungen_auffrischen(int $klasseId, ?int $teilnehmerId = null): void
{
    $stmt = db()->prepare('SELECT t.id, t.spitzname, t.kennung, k.name FROM teilnehmer t JOIN klasse k ON k.id = t.klasse_id
        WHERE t.klasse_id = ? AND (? IS NULL OR t.id = ?)');
    $stmt->execute([$klasseId, $teilnehmerId, $teilnehmerId]);
    foreach ($stmt->fetchAll() as $t) {
        $neu = teilnehmer_kennung($t['name'], $t['spitzname'], (int) $t['id']);
        if ($neu !== $t['kennung'] && ordner_umziehen($t['kennung'], $neu)) {
            db()->prepare('UPDATE teilnehmer SET kennung = ? WHERE id = ?')->execute([$neu, $t['id']]);
        }
    }
}

/**
 * One-time move to the folder names of 13.12.2026 (database user_version 1): teachers "lehrer-x" become
 * "teacher-x", participants "<class code>-<nickname>" become "<class name>-<nickname>".
 */
function ordner_umbenennen(PDO $pdo): void
{
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() >= 1) {
        return;
    }
    foreach ($pdo->query('SELECT id, benutzername, kennung FROM lehrer')->fetchAll() as $l) {
        $neu = lehrer_kennung($l['benutzername']);
        if (ordner_umziehen($l['kennung'], $neu)) {
            $pdo->prepare('UPDATE lehrer SET kennung = ? WHERE id = ?')->execute([$neu, $l['id']]);
        }
    }
    foreach ($pdo->query('SELECT id FROM klasse')->fetchAll(PDO::FETCH_COLUMN) as $klasseId) {
        kennungen_auffrischen((int) $klasseId);
    }
    $pdo->exec('PRAGMA user_version = 1');
}
