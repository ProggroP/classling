<?php
// Wrapper in front of layerling's store.php. It sits in the web root (where layerling is) as store.php, the
// original outside as vendor/layerling-store.php, so that nobody can call it directly.
// It takes the place of a reverse proxy: check the login, set the user, load the original.
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/session.php';

$wer = angemeldet();
if ($wer === null) {
    // Without a user, store.php would open up the whole folder, so never let such a request through.
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['enabled' => false, 'projects' => [], 'error' => t('error.login_first')]);
    exit;
}

// Settings for layerling. In store.php getenv() wins over $_SERVER, so set both,
// so that a web server default does not silently override them.
$teachers = $wer['rolle'] === 'lehrer' ? $wer['kennung'] : '';
$werte = [
    'LAYERLING_USER_HEADER'         => KURS_BENUTZER_HEADER,
    'LAYERLING_TEACHERS'            => $teachers,
    'LAYERLING_SHARED_PROJECTS_DIR' => KURS_ENTWUERFE,
    // Our editor page (edit.php) frames layerling and opens designs with layerling:open.
    'LAYERLING_EMBED_HOST_ORIGINS'  => einbettende_herkuenfte(),
];
foreach ($werte as $name => $wert) {
    putenv($name . '=' . $wert);
    $_SERVER[$name] = $wert;
    $_ENV[$name] = $wert;
}

// Drop a header of the same name sent by the browser and set it from the session.
$schluessel = 'HTTP_' . strtoupper(str_replace('-', '_', KURS_BENUTZER_HEADER));
foreach (array_keys($_SERVER) as $key) {
    if (strcasecmp((string) $key, KURS_BENUTZER_HEADER) === 0 || strcasecmp((string) $key, $schluessel) === 0
        || strcasecmp((string) $key, strtoupper(str_replace('-', '_', KURS_BENUTZER_HEADER))) === 0) {
        unset($_SERVER[$key]);
    }
}
$_SERVER[$schluessel] = $wer['kennung'];

// Starter designs waiting for a class date arrive with the first request from then on.
if ($wer['rolle'] !== 'lehrer') {
    require_once dirname(__DIR__) . '/lib/termine.php';
    faellige_vorlagen_verteilen((int) $wer['klasse_id']);
}

if (!is_dir(KURS_ENTWUERFE)) {
    mkdir(KURS_ENTWUERFE, 0770, true);
}

require dirname(__DIR__) . '/vendor/layerling-store.php';
