<?php
// Brücke zu layerling: setzt im Browser "neue Entwürfe auf dem Server" und die Sprache, öffnet die Startseite.
// Der statische Export fragt den Server nicht nach Vorgaben, deshalb dieser Weg über localStorage.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/layout.php';

if (angemeldet() === null) {
    umleiten('');
}

// Sprache an layerling weitergeben, sofern layerling sie kennt.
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
  // Kein „Als App installieren“: die App startet ohne Anmeldung und bliebe auf Kursrechnern zurück.
  localStorage.setItem("layerling.installHintDismissed", "1");
  // No "keep data persistently?" prompt in Firefox: the design that counts is on the server, the browser copy is
  // only a working copy, and on shared classroom computers nobody should be asked this.
  localStorage.setItem("layerling.persistentStorageAsked", "1");
  // Sprache nur setzen, wenn sie sich bei uns geändert hat oder layerling noch keine hat (nach dem Abmelden):
  // wer in layerling selbst eine andere Sprache wählt, behält sie.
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
