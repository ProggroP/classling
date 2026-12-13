<?php
// Einstellungen. Auf dem Server liegt eine eigene config.local.php daneben, die diese Werte überschreibt.
declare(strict_types=1);

if (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

/**
 * layerling muss an der Wurzel einer Adresse liegen (README: kein Unterordner). Die App liegt deshalb
 * im Unterordner /class/ derselben Adresse; das Sitzungs-Cookie gilt für die ganze Adresse, damit
 * store.php an der Wurzel es sieht.
 */
defined('KURS_COOKIE_PFAD') || define('KURS_COOKIE_PFAD', '/');
defined('KURS_APP_PFAD') || define('KURS_APP_PFAD', '/class/');

/**
 * Address printed on the login slips, e.g. "classling.example.org". Empty: the host the browser asked for.
 * Set it in config.local.php when the server sees an internal name behind a proxy.
 */
defined('KURS_ADRESSE') || define('KURS_ADRESSE', '');

/** Datenordner außerhalb des Webroots. */
defined('KURS_DATEN') || define('KURS_DATEN', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data');

/** Der Ordner, den layerling als LAYERLING_SHARED_PROJECTS_DIR bekommt. */
defined('KURS_ENTWUERFE') || define('KURS_ENTWUERFE', KURS_DATEN . DIRECTORY_SEPARATOR . 'designs');

/**
 * Bis 13.12.2026 hießen Ordner und Dateien deutsch (daten/, entwuerfe/, sitzungen/, vorlagen/, kurs.sqlite).
 * Beim ersten Aufruf mit neuem Code einmal umbenennen; danach kosten die Prüfungen nur ein paar stat-Aufrufe.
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

/** Nach so langer Zeit ohne Anfrage (auch Speichern in layerling zählt) ist die Sitzung zu Ende. */
defined('KURS_LEERLAUF_SEKUNDEN') || define('KURS_LEERLAUF_SEKUNDEN', 4 * 3600);

/** Header, über den der Wrapper layerling den Benutzer mitteilt. Wird vom Wrapper selbst gesetzt, nie vom Browser. */
const KURS_BENUTZER_HEADER = 'X-Classling-User';
