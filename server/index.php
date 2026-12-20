<?php
// layerling's start page (index.html of the export), served through PHP so that a participant gets the editor
// profile of their class (lib/profil.php). build.sh puts this file at public/index.php; the web server prefers it
// to index.html (DirectoryIndex in public.htaccess, and php -S does so by itself). layerling's service worker asks
// the network first for the page, so a changed profile takes effect with the next start.
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/session.php';
require_once dirname(__DIR__) . '/lib/profil.php';

$html = (string) file_get_contents(__DIR__ . '/index.html');
$wer = angemeldet();
session_write_close();
$profil = $wer !== null && $wer['rolle'] !== 'lehrer' ? klassen_profil((int) $wer['klasse_id']) : null;
if ($profil !== null) {
    // Into the head, before layerling's scripts.
    $html = (string) preg_replace('/<head([^>]*)>/i',
        '<head$1><script type="application/json" id="layerling-editor-profile">' . $profil . '</script>', $html, 1);
}
header('Content-Type: text/html; charset=utf-8');
// Personal page: never in a shared cache, always fresh.
header('Cache-Control: private, no-store');
echo $html;
