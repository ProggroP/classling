<?php
// Selbsttest nach dem Upload. Zeigt nur Ja/Nein und Grenzwerte, keine Pfade oder Daten.
// Nach erfolgreichem Test löschen (bauen.sh legt sie bei jedem Bauen neu an, hochladen.py lässt sie weg).
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/config.php';

$pruefungen = [];
$ok = static function (string $was, bool $erfuellt, string $hinweis = '') use (&$pruefungen): void {
    $pruefungen[] = [$was, $erfuellt, $hinweis];
};

$ok('PHP 8.1 oder neuer', version_compare(PHP_VERSION, '8.1.0', '>='), 'gefunden: ' . PHP_VERSION);
$ok('SQLite (pdo_sqlite)', extension_loaded('pdo_sqlite'));
$ok('Sitzungen (session)', extension_loaded('session'));
$ok('ZipArchive (optional)', true, class_exists('ZipArchive')
    ? 'vorhanden: hochgeladene .lyl werden genau geprüft'
    : 'fehlt: hochgeladene .lyl werden nur an der ZIP-Kennung erkannt, wie in layerling selbst');
$ok('layerling-store.php außerhalb des Webroots', is_file(dirname(__DIR__, 2) . '/vendor/layerling-store.php'));

$daten = KURS_DATEN;
if (!is_dir($daten)) {
    @mkdir($daten, 0770, true);
}
$ok('Datenordner beschreibbar', is_dir($daten) && is_writable($daten));
$ok('Datenordner liegt nicht im Webroot', !str_starts_with(realpath($daten) ?: $daten, realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: "\0"));

try {
    require_once dirname(__DIR__, 2) . '/lib/db.php';
    db()->query('SELECT 1');
    $ok('Datenbank anlegbar', true);
} catch (Throwable $e) {
    $ok('Datenbank anlegbar', false, $e->getMessage());
}

$ueberCloudflare = isset($_SERVER['HTTP_CF_CONNECTING_IP']) && client_ip() !== ($_SERVER['REMOTE_ADDR'] ?? '');
$ok('Echte Besucher-Adresse erkannt (Sperre nach Fehlversuchen)', true, $ueberCloudflare
    ? 'über Cloudflare: CF-Connecting-IP wird genutzt'
    : (isset($_SERVER['HTTP_CF_CONNECTING_IP'])
        ? (($_SERVER['HTTP_CF_CONNECTING_IP'] === ($_SERVER['REMOTE_ADDR'] ?? ''))
            ? 'über Cloudflare, der Webserver setzt die echte Adresse schon selbst ein'
            : 'Achtung: über Cloudflare, aber PHP sieht eine andere Adresse (' . (filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) ? 'öffentlich' : 'privat/intern') . ')')
        : 'direkt, ohne Cloudflare'));

$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$ok('HTTPS', $https, 'ohne HTTPS bekommt das Sitzungs-Cookie kein „secure“');

$mb = static function (string $wert): int {
    $zahl = (int) $wert;
    return match (strtolower(substr(trim($wert), -1))) { 'g' => $zahl * 1024, 'k' => intdiv($zahl, 1024), 'm' => $zahl, default => intdiv($zahl, 1024 * 1024) };
};
$upload = ini_get('upload_max_filesize') ?: '?';
$post = ini_get('post_max_size') ?: '?';
$ok('Upload-Grenze mindestens 32 MB', $mb($upload) >= 32 && $mb($post) >= 32, "upload_max_filesize {$upload}, post_max_size {$post} (.user.ini wirkt evtl. erst nach einigen Minuten)");
$ok('Zeitzone Europe/Berlin', date_default_timezone_get() === 'Europe/Berlin');

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
$alle = !in_array(false, array_column($pruefungen, 1), true);
?><!DOCTYPE html>
<html lang="de"><head><meta charset="utf-8"><title>Selbsttest – classling</title><link rel="stylesheet" href="classling.css?v=<?= (int) @filemtime(__DIR__ . '/classling.css') ?>"></head>
<body><main class="seite schmal">
<h1>Selbsttest</h1>
<div class="hinweis <?= $alle ? 'ok' : 'fehler' ?>"><?= $alle ? 'Alles in Ordnung. Diese Datei jetzt löschen.' : 'Nicht alles in Ordnung, siehe unten.' ?></div>
<table>
<?php foreach ($pruefungen as [$was, $erfuellt, $hinweis]): ?>
<tr><td><?= $erfuellt ? '✅' : '❌' ?></td><td><?= htmlspecialchars($was) ?><?php if ($hinweis !== ''): ?><br><span class="gedaempft"><?= htmlspecialchars($hinweis) ?></span><?php endif; ?></td></tr>
<?php endforeach; ?>
</table>
</main></body></html>
