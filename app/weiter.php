<?php
// Brücke zu layerling: setzt im Browser "neue Entwürfe auf dem Server" und öffnet die Startseite.
// Der statische Export fragt den Server nicht nach Vorgaben, deshalb dieser Weg über localStorage.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/layout.php';

if (angemeldet() === null) {
    umleiten('');
}

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
?><!DOCTYPE html>
<html lang="de">
<head><meta charset="utf-8"><title>layerling wird geöffnet …</title><link rel="stylesheet" href="<?= KURS_APP_PFAD ?>kurs.css"></head>
<body>
<main class="seite schmal"><p>layerling wird geöffnet …</p><p><a href="/">Weiter</a></p></main>
<script>
try {
  localStorage.setItem("layerling.newDesignsOnServer", "1");
  // Kein „Als App installieren“: die App startet ohne Anmeldung und bliebe auf Kursrechnern zurück.
  localStorage.setItem("layerling.installHintDismissed", "1");
} catch (e) {}
location.replace("/");
</script>
</body>
</html>
