<?php
// Bridge to layerling: prepares it in the browser (layerling_vorbereiten_js) and opens its start page.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/layout.php';

if (angemeldet() === null) {
    umleiten('');
}

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
?><!DOCTYPE html>
<html lang="<?= h(sprache()) ?>">
<head><meta charset="utf-8"><title><?= th('open.title') ?></title><link rel="stylesheet" href="<?= h(css_adresse()) ?>"></head>
<body>
<main class="seite schmal"><p><?= th('open.title') ?></p><p><a href="/"><?= th('open.continue') ?></a></p></main>
<script>
<?= layerling_vorbereiten_js() ?>

location.replace("/");
</script>
</body>
</html>
