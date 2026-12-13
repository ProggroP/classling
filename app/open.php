<?php
// Bridge to layerling: sets "new designs on the server" and the language in the browser, opens the start page.
// The static export does not ask the server for defaults, hence this way through localStorage.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/layout.php';

if (angemeldet() === null) {
    umleiten('');
}

// Pass the language on to layerling, if layerling knows it.
$fuerLayerling = in_array(sprache(), LAYERLING_SPRACHEN, true) ? sprache() : null;

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
?><!DOCTYPE html>
<html lang="<?= h(sprache()) ?>">
<head><meta charset="utf-8"><title><?= th('open.title') ?></title><link rel="stylesheet" href="<?= h(css_adresse()) ?>"></head>
<body>
<main class="seite schmal"><p><?= th('open.title') ?></p><p><a href="/"><?= th('open.continue') ?></a></p></main>
<script>
try {
  localStorage.setItem("layerling.newDesignsOnServer", "1");
  // No "Install as app": the app would start without login and stay behind on classroom computers.
  localStorage.setItem("layerling.installHintDismissed", "1");
  // No "keep data persistently?" prompt in Firefox: the design that counts is on the server, the browser copy is
  // only a working copy, and on shared classroom computers nobody should be asked this.
  localStorage.setItem("layerling.persistentStorageAsked", "1");
  // Set the language only when it changed here or layerling has none yet (after logging out):
  // whoever picks another language in layerling itself keeps it.
  var sprache = <?= json_encode($fuerLayerling) ?>;
  if (sprache && (!localStorage.getItem("layerling.language") || localStorage.getItem("classling.layerlingLanguage") !== sprache)) {
    localStorage.setItem("layerling.language", sprache);
    localStorage.setItem("classling.layerlingLanguage", sprache);
  }
} catch (e) {}
location.replace("/");
</script>
</body>
</html>
