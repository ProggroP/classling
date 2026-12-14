<?php
// Settings. On the server, a config.local.php next to this file overrides these values.
declare(strict_types=1);

if (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

/**
 * layerling has to sit at the root of an address (its README: no subfolder). So the app lives in the
 * subfolder /class/ of the same address; the session cookie is valid for the whole address, so that
 * store.php at the root sees it.
 */
defined('KURS_COOKIE_PFAD') || define('KURS_COOKIE_PFAD', '/');
defined('KURS_APP_PFAD') || define('KURS_APP_PFAD', '/class/');

/**
 * Address printed on the login slips, e.g. "classling.example.org". Empty: the host the browser asked for.
 * Set it in config.local.php when the server sees an internal name behind a proxy.
 */
defined('KURS_ADRESSE') || define('KURS_ADRESSE', '');

/** Data folder outside the web root. */
defined('KURS_DATEN') || define('KURS_DATEN', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data');

/** The folder layerling gets as LAYERLING_SHARED_PROJECTS_DIR. */
defined('KURS_ENTWUERFE') || define('KURS_ENTWUERFE', KURS_DATEN . DIRECTORY_SEPARATOR . 'designs');

/**
 * Until 13 Dec 2026 folders and files had German names (daten/, entwuerfe/, sitzungen/, vorlagen/, kurs.sqlite).
 * Rename them once on the first request with the new code; after that the checks cost only a few stat calls.
 */
function daten_umstellen(): void
{
    $alt = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'daten';
    if (!is_dir(KURS_DATEN) && is_dir($alt)) {
        @rename($alt, KURS_DATEN);
    }
    foreach (['entwuerfe' => 'designs', 'sitzungen' => 'sessions', 'vorlagen' => 'starters', 'kurs.sqlite' => 'classling.sqlite',
        'kurs.sqlite-wal' => 'classling.sqlite-wal', 'kurs.sqlite-shm' => 'classling.sqlite-shm'] as $von => $nach) {
        $von = KURS_DATEN . DIRECTORY_SEPARATOR . $von;
        $nach = KURS_DATEN . DIRECTORY_SEPARATOR . $nach;
        if (file_exists($von) && !file_exists($nach)) {
            @rename($von, $nach);
        }
    }
}
daten_umstellen();

date_default_timezone_set('Europe/Berlin');

/** After this long without a request (saving in layerling counts too) the session ends. */
defined('KURS_LEERLAUF_SEKUNDEN') || define('KURS_LEERLAUF_SEKUNDEN', 4 * 3600);

/**
 * Origins that may frame layerling and open designs in it (LAYERLING_EMBED_HOST_ORIGINS, comma list).
 * Empty: this address itself, since edit.php lives here next to layerling. Set it in config.local.php only
 * when that guess is wrong behind a proxy, e.g. 'https://classling.example.org'.
 */
defined('KURS_EINBETTEN') || define('KURS_EINBETTEN', '');

/**
 * The value for LAYERLING_EMBED_HOST_ORIGINS. From the Host header with http and https both: behind a proxy
 * PHP does not reliably see the scheme the browser used, and both name only this address.
 */
function einbettende_herkuenfte(): string
{
    if (KURS_EINBETTEN !== '') {
        return KURS_EINBETTEN;
    }
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if (!preg_match('/^[a-z0-9.-]+(:\d{1,5})?$/', $host)) {
        return '';
    }
    return 'https://' . $host . ',http://' . $host;
}

/** Header through which the wrapper tells layerling the user. Set by the wrapper itself, never by the browser. */
const KURS_BENUTZER_HEADER = 'X-Classling-User';
