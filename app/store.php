<?php
// Wrapper vor layerlings store.php. Liegt im Webroot (dort, wo layerling liegt) als store.php, das
// Original außerhalb als vendor/layerling-store.php, damit niemand es direkt aufrufen kann.
// Er ersetzt den Reverse-Proxy: Anmeldung prüfen, Benutzer setzen, Original laden.
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/sitzung.php';

$wer = angemeldet();
if ($wer === null) {
    // Ohne Benutzer gäbe store.php den ganzen Ordner frei, also nie durchlassen.
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['enabled' => false, 'projects' => [], 'error' => 'Bitte zuerst anmelden.']);
    exit;
}

// Einstellungen für layerling. getenv() hat in store.php Vorrang vor $_SERVER, also beides setzen,
// damit eine Vorgabe des Webservers sie nicht still überschreibt.
$teachers = $wer['rolle'] === 'lehrer' ? $wer['kennung'] : '';
$werte = [
    'LAYERLING_USER_HEADER'         => KURS_BENUTZER_HEADER,
    'LAYERLING_TEACHERS'            => $teachers,
    'LAYERLING_SHARED_PROJECTS_DIR' => KURS_ENTWUERFE,
];
foreach ($werte as $name => $wert) {
    putenv($name . '=' . $wert);
    $_SERVER[$name] = $wert;
    $_ENV[$name] = $wert;
}

// Einen vom Browser mitgeschickten Header gleichen Namens verwerfen und aus der Sitzung setzen.
$schluessel = 'HTTP_' . strtoupper(str_replace('-', '_', KURS_BENUTZER_HEADER));
foreach (array_keys($_SERVER) as $key) {
    if (strcasecmp((string) $key, KURS_BENUTZER_HEADER) === 0 || strcasecmp((string) $key, $schluessel) === 0
        || strcasecmp((string) $key, strtoupper(str_replace('-', '_', KURS_BENUTZER_HEADER))) === 0) {
        unset($_SERVER[$key]);
    }
}
$_SERVER[$schluessel] = $wer['kennung'];

if (!is_dir(KURS_ENTWUERFE)) {
    mkdir(KURS_ENTWUERFE, 0770, true);
}

require dirname(__DIR__) . '/vendor/layerling-store.php';
