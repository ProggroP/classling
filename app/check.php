<?php
// Self-test after the upload. Shows only yes/no and limits, no paths or data.
// Delete after a successful test (build.sh puts it back on every build, upload.py leaves it out).
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/config.php';
require_once dirname(__DIR__, 2) . '/lib/version.php';

$pruefungen = [];
$ok = static function (string $was, bool $erfuellt, string $hinweis = '') use (&$pruefungen): void {
    $pruefungen[] = [$was, $erfuellt, $hinweis];
};

$ok('PHP 8.1 or newer', version_compare(PHP_VERSION, '8.1.0', '>='), 'found: ' . PHP_VERSION);
$ok('SQLite (pdo_sqlite)', extension_loaded('pdo_sqlite'));
$ok('Sessions (session)', extension_loaded('session'));
$ok('ZipArchive (optional)', true, class_exists('ZipArchive')
    ? 'present: uploaded .lyl files are checked thoroughly'
    : 'missing: uploaded .lyl files are only recognised by their ZIP signature, as in layerling itself');
$ok('Versions', true, build_versionen() ?: 'not recorded: run ./build.sh');
$ok('layerling-store.php outside the web root', is_file(dirname(__DIR__, 2) . '/vendor/layerling-store.php'));

$daten = KURS_DATEN;
if (!is_dir($daten)) {
    @mkdir($daten, 0770, true);
}
$ok('Data folder writable', is_dir($daten) && is_writable($daten));
$ok('Data folder is not inside the web root', !str_starts_with(realpath($daten) ?: $daten, realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: "\0"));

try {
    require_once dirname(__DIR__, 2) . '/lib/db.php';
    db()->query('SELECT 1');
    $ok('Database can be created', true);
} catch (Throwable $e) {
    $ok('Database can be created', false, $e->getMessage());
}

$ueberCloudflare = isset($_SERVER['HTTP_CF_CONNECTING_IP']) && client_ip() !== ($_SERVER['REMOTE_ADDR'] ?? '');
$ok('Real visitor address detected (lock after failed logins)', true, $ueberCloudflare
    ? 'via Cloudflare: CF-Connecting-IP is used'
    : (isset($_SERVER['HTTP_CF_CONNECTING_IP'])
        ? (($_SERVER['HTTP_CF_CONNECTING_IP'] === ($_SERVER['REMOTE_ADDR'] ?? ''))
            ? 'via Cloudflare, the web server already puts in the real address itself'
            : 'Warning: via Cloudflare, but PHP sees another address (' . (filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) ? 'public' : 'private/internal') . ')')
        : 'direct, without Cloudflare'));

$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$ok('HTTPS', $https, 'without HTTPS the session cookie does not get "secure"');

$mb = static function (string $wert): int {
    $zahl = (int) $wert;
    return match (strtolower(substr(trim($wert), -1))) { 'g' => $zahl * 1024, 'k' => intdiv($zahl, 1024), 'm' => $zahl, default => intdiv($zahl, 1024 * 1024) };
};
$upload = ini_get('upload_max_filesize') ?: '?';
$post = ini_get('post_max_size') ?: '?';
$ok('Upload limit at least 32 MB', $mb($upload) >= 32 && $mb($post) >= 32, "upload_max_filesize {$upload}, post_max_size {$post} (.user.ini may take a few minutes to take effect)");
$ok('Time zone Europe/Berlin', date_default_timezone_get() === 'Europe/Berlin');

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
$alle = !in_array(false, array_column($pruefungen, 1), true);
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>Self-test – classling</title><link rel="stylesheet" href="classling.css?v=<?= (int) @filemtime(__DIR__ . '/classling.css') ?>"></head>
<body><main class="seite schmal">
<h1>Self-test</h1>
<div class="hinweis <?= $alle ? 'ok' : 'fehler' ?>"><?= $alle ? 'All good. Delete this file now.' : 'Not all good, see below.' ?></div>
<table>
<?php foreach ($pruefungen as [$was, $erfuellt, $hinweis]): ?>
<tr><td><?= $erfuellt ? '✅' : '❌' ?></td><td><?= htmlspecialchars($was) ?><?php if ($hinweis !== ''): ?><br><span class="gedaempft"><?= htmlspecialchars($hinweis) ?></span><?php endif; ?></td></tr>
<?php endforeach; ?>
</table>
</main></body></html>
