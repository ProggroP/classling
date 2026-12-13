<?php
// Translations. The texts are in lang/<code>.json (how-to in lang/README.md); English is the reference.
// Order of the language choice: picked explicitly (cookie) > language of the class (participants) > default.
declare(strict_types=1);

require_once __DIR__ . '/config.php';

defined('KURS_STANDARD_SPRACHE') || define('KURS_STANDARD_SPRACHE', 'en');
const KURS_SPRACH_ORDNER = __DIR__ . '/../lang';
const KURS_SPRACH_COOKIE = 'classling_lang';

/** Languages layerling itself knows (apps/web/src/lib/languages.ts). Only these are passed on to layerling. */
const LAYERLING_SPRACHEN = ['en', 'ms', 'cs', 'da', 'de', 'es', 'fr', 'it', 'hu', 'nl', 'nb', 'pl', 'pt-pt', 'pt-br',
    'ro', 'sl', 'fi', 'sv', 'tr', 'ru', 'he', 'ar', 'th', 'ko', 'ja', 'zh-cn', 'zh-tw'];

/** Available languages: code => name in that language, English first, then by name. */
function sprachen(): array
{
    static $liste = null;
    if ($liste !== null) {
        return $liste;
    }
    $liste = [];
    foreach (glob(KURS_SPRACH_ORDNER . '/*.json') ?: [] as $datei) {
        $code = basename($datei, '.json');
        if (!preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,4})?$/', $code)) {
            continue;
        }
        $texte = sprachdatei($code);
        $liste[$code] = (string) ($texte['_language'] ?? $code);
    }
    uksort($liste, static fn ($a, $b) => $a === 'en' ? -1 : ($b === 'en' ? 1 : strcmp($liste[$a], $liste[$b])));
    return $liste;
}

function sprachdatei(string $code): array
{
    static $cache = [];
    if (!isset($cache[$code])) {
        $roh = @file_get_contents(KURS_SPRACH_ORDNER . '/' . $code . '.json');
        $daten = $roh === false ? null : json_decode($roh, true);
        $cache[$code] = is_array($daten) ? $daten : [];
    }
    return $cache[$code];
}

/** Language of the class, set by angemeldet() for participants. */
function sprache_vorgabe(?string $code = null): ?string
{
    static $vorgabe = null;
    if ($code !== null) {
        $vorgabe = $code;
    }
    return $vorgabe;
}

/** Language picked explicitly, from the cookie; otherwise null. */
function sprache_gewaehlt(): ?string
{
    $c = (string) ($_COOKIE[KURS_SPRACH_COOKIE] ?? '');
    return isset(sprachen()[$c]) ? $c : null;
}

function sprache(): string
{
    $v = sprache_vorgabe();
    return sprache_gewaehlt()
        ?? ($v !== null && isset(sprachen()[$v]) ? $v : null)
        ?? (isset(sprachen()[KURS_STANDARD_SPRACHE]) ? KURS_STANDARD_SPRACHE : 'en');
}

/**
 * Switching with ?lang=xx (the picker at the bottom of every page): remember it and reload without the parameter.
 * Runs when the file is included, before any output.
 */
function sprache_wechseln(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || !isset($_GET['lang'])) {
        return;
    }
    $code = (string) $_GET['lang'];
    if (isset(sprachen()[$code])) {
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        setcookie(KURS_SPRACH_COOKIE, $code, ['expires' => time() + 365 * 86400, 'path' => KURS_COOKIE_PFAD,
            'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    }
    $rest = $_GET;
    unset($rest['lang']);
    $pfad = strtok((string) ($_SERVER['REQUEST_URI'] ?? KURS_APP_PFAD), '?');
    header('Location: ' . $pfad . ($rest ? '?' . http_build_query($rest) : ''));
    exit;
}
sprache_wechseln();

/** Text for a key, {placeholders} replaced. Missing in the language: English; missing there too: the key. */
function t(string $schluessel, array $werte = []): string
{
    $text = sprachdatei(sprache())[$schluessel] ?? sprachdatei('en')[$schluessel] ?? $schluessel;
    if (!is_string($text)) {
        $text = $schluessel;
    }
    if ($werte) {
        $ersetzen = [];
        foreach ($werte as $name => $wert) {
            $ersetzen['{' . $name . '}'] = (string) $wert;
        }
        $text = strtr($text, $ersetzen);
    }
    return $text;
}

/** Like t(), but ready for HTML: escaped, **bold** becomes <strong>. */
function th(string $schluessel, array $werte = []): string
{
    $html = htmlspecialchars(t($schluessel, $werte), ENT_QUOTES, 'UTF-8');
    return preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $html) ?? $html;
}

/** A point in time, short: "today 10:19" or a date in the language's format. */
function wann(int $zeit): string
{
    return date('Y-m-d', $zeit) === date('Y-m-d')
        ? t('time.today', ['time' => date('H:i', $zeit)])
        : date(t('time.format'), $zeit);
}
