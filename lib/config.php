<?php
// Einstellungen. Auf dem Server liegt eine eigene config.local.php daneben, die diese Werte überschreibt.
declare(strict_types=1);

if (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

/**
 * layerling muss an der Wurzel einer Adresse liegen (README: kein Unterordner). Die App liegt deshalb
 * im Unterordner /klasse/ derselben Adresse; das Sitzungs-Cookie gilt für die ganze Adresse, damit
 * store.php an der Wurzel es sieht.
 */
defined('KURS_COOKIE_PFAD') || define('KURS_COOKIE_PFAD', '/');
defined('KURS_APP_PFAD') || define('KURS_APP_PFAD', '/klasse/');

/** Datenordner außerhalb des Webroots. */
defined('KURS_DATEN') || define('KURS_DATEN', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'daten');

/** Der Ordner, den layerling als LAYERLING_SHARED_PROJECTS_DIR bekommt. */
defined('KURS_ENTWUERFE') || define('KURS_ENTWUERFE', KURS_DATEN . DIRECTORY_SEPARATOR . 'entwuerfe');

date_default_timezone_set('Europe/Berlin');

/** Nach so langer Zeit ohne Anfrage (auch Speichern in layerling zählt) ist die Sitzung zu Ende. */
defined('KURS_LEERLAUF_SEKUNDEN') || define('KURS_LEERLAUF_SEKUNDEN', 4 * 3600);

/** Header, über den der Wrapper layerling den Benutzer mitteilt. Wird vom Wrapper selbst gesetzt, nie vom Browser. */
const KURS_BENUTZER_HEADER = 'X-Kurs-User';
