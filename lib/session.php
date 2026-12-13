<?php
// Sitzung, Anmeldestatus und CSRF-Schutz, gemeinsam für App-Seiten und den store.php-Wrapper.
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

function sitzung_starten(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    // Eigener Ordner und eigene Lebensdauer: Der PHP-Standard räumt nach 24 Minuten ab, und layerling
    // speichert erst, wenn sich etwas ändert. Wer länger nachdenkt, verlöre sonst beim Speichern die Sitzung.
    $ordner = KURS_DATEN . DIRECTORY_SEPARATOR . 'sessions';
    if (!is_dir($ordner)) {
        mkdir($ordner, 0770, true);
    }
    session_save_path($ordner);
    ini_set('session.gc_maxlifetime', (string) KURS_LEERLAUF_SEKUNDEN);
    session_name('classling');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => KURS_COOKIE_PFAD,
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Angemeldete Person oder null, jedes Mal gegen die Datenbank geprüft: Wer gelöscht wurde oder
 * dessen Klasse ruht, ist sofort draußen.
 * Ergebnis: ['rolle' => 'lehrer'|'teilnehmer', 'id' => …, 'kennung' => …, 'anzeige' => …, 'klasse_id' => …|null]
 */
function angemeldet(): ?array
{
    sitzung_starten();
    $wer = $_SESSION['wer'] ?? null;
    if (!is_array($wer) || !isset($wer['rolle'], $wer['id'])) {
        return null;
    }
    // Wer vergessen hat, sich abzumelden, ist nach einiger Zeit ohne Aktivität draußen.
    $zuletzt = (int) ($_SESSION['aktiv'] ?? 0);
    if ($zuletzt > 0 && time() - $zuletzt > KURS_LEERLAUF_SEKUNDEN) {
        $_SESSION = [];
        return null;
    }
    $_SESSION['aktiv'] = time();
    if ($wer['rolle'] === 'lehrer') {
        $stmt = db()->prepare('SELECT id, name, kennung FROM lehrer WHERE id = ?');
        $stmt->execute([$wer['id']]);
        $z = $stmt->fetch();
        return $z ? ['rolle' => 'lehrer', 'id' => (int) $z['id'], 'kennung' => $z['kennung'], 'anzeige' => $z['name'], 'klasse_id' => null] : null;
    }
    $stmt = db()->prepare(
        'SELECT t.id, t.spitzname, t.kennung, t.klasse_id, k.name AS klasse, k.sprache FROM teilnehmer t
         JOIN klasse k ON k.id = t.klasse_id WHERE t.id = ? AND k.aktiv = 1'
    );
    $stmt->execute([$wer['id']]);
    $z = $stmt->fetch();
    if ($z) {
        sprache_vorgabe($z['sprache']);
    }
    return $z ? ['rolle' => 'teilnehmer', 'id' => (int) $z['id'], 'kennung' => $z['kennung'], 'anzeige' => $z['spitzname'],
        'klasse_id' => (int) $z['klasse_id'], 'klasse' => $z['klasse']] : null;
}

function anmelden(string $rolle, int $id): void
{
    sitzung_starten();
    session_regenerate_id(true);
    $_SESSION = ['wer' => ['rolle' => $rolle, 'id' => $id], 'aktiv' => time()];
}

function abmelden(): void
{
    sitzung_starten();
    $_SESSION = [];
    session_destroy();
    // Cookie mit löschen: die .htaccess leitet ohne dieses Cookie von "/" zur Anmeldung.
    $p = session_get_cookie_params();
    setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'],
        'httponly' => true, 'samesite' => 'Lax']);
}

function csrf_token(): string
{
    sitzung_starten();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_feld(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

/** Bricht ab, wenn ein POST kein gültiges Token trägt. */
function csrf_pruefen(): void
{
    sitzung_starten();
    $token = $_POST['csrf'] ?? '';
    if (!is_string($token) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $token)) {
        http_response_code(400);
        exit(t('error.csrf'));
    }
}

/** Seite nur für Lehrkräfte. */
function lehrer_pflicht(): array
{
    $wer = angemeldet();
    if ($wer === null || $wer['rolle'] !== 'lehrer') {
        umleiten('');
    }
    return $wer;
}

function umleiten(string $seite): never
{
    header('Location: ' . KURS_APP_PFAD . $seite);
    exit;
}

function h(?string $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Kurze Meldung für die nächste Seite. */
function meldung(?string $text = null): ?string
{
    sitzung_starten();
    if ($text !== null) {
        $_SESSION['meldung'] = $text;
        return null;
    }
    $m = $_SESSION['meldung'] ?? null;
    unset($_SESSION['meldung']);
    return $m;
}
