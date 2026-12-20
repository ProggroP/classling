<?php
// Hands out one file of a class's course material: to the participants of that class and to its teacher, nobody else.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/session.php';
require_once dirname(__DIR__, 2) . '/lib/material.php';

$wer = angemeldet();
if ($wer === null) {
    umleiten('');
}

$klasseId = (int) ($_GET['class'] ?? 0);
if ($wer['rolle'] === 'lehrer') {
    $stmt = db()->prepare('SELECT 1 FROM klasse WHERE id = ? AND lehrer_id = ?');
    $stmt->execute([$klasseId, $wer['id']]);
    $darf = (bool) $stmt->fetchColumn();
} else {
    $darf = $klasseId === $wer['klasse_id'];
}
$datei = (string) ($_GET['file'] ?? '');
if ($darf && $wer['rolle'] !== 'lehrer') {
    // Participants get a file only once it is released (from its class date on).
    $darf = in_array($datei, array_column(material_sichtbar($klasseId), 'datei'), true);
}
$pfad = $darf ? material_pfad($klasseId, $datei) : null;
if ($pfad === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit(t('material.not_found'));
}

// PDFs, pictures and media open in the browser; everything else is downloaded. Nothing is ever shown as a page
// of this address (no HTML, no SVG inline), and the sandbox keeps even a mislabelled file from running scripts here.
$name = basename($pfad);
$typen = [
    'pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif',
    'webp' => 'image/webp', 'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mp3' => 'audio/mpeg',
];
$endung = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
$typ = $typen[$endung] ?? 'application/octet-stream';
$art = isset($typen[$endung]) ? 'inline' : 'attachment';
$ascii = preg_replace('/[^\x20-\x7e]|["\\\\]/', '_', $name) ?? 'download';

header('Content-Type: ' . $typ);
header('Content-Length: ' . filesize($pfad));
header("Content-Disposition: {$art}; filename=\"{$ascii}\"; filename*=UTF-8''" . rawurlencode($name));
header('X-Content-Type-Options: nosniff');
if ($endung !== 'pdf') {
    // Not for PDFs: Chrome's PDF viewer refuses to run in a sandboxed page, and a PDF cannot run scripts here anyway.
    header("Content-Security-Policy: sandbox; default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'");
}
header('Cache-Control: private, no-cache');
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', (int) filemtime($pfad)) . ' GMT');
// The session lock is not needed while the file streams; other tabs of the same person go on at once.
session_write_close();
readfile($pfad);
