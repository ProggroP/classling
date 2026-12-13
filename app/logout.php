<?php
// Abmelden: Sitzung beenden und layerlings Speicher im Browser leeren. Auf einem gemeinsam genutzten
// Kurs-PC sähe sonst die nächste Person im Tab „Browser“, was die vorige dort abgelegt hat.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/layout.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    umleiten('');
}
csrf_pruefen();
abmelden();

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
// Kein Clear-Site-Data: "storage" würde auch den Service Worker samt Offline-Cache (fast 1000 Dateien)
// entfernen, und jede Anmeldung im Kursraum lüde alles neu.
?><!DOCTYPE html>
<html lang="<?= h(sprache()) ?>">
<head><meta charset="utf-8"><title><?= th('logout.title') ?></title><link rel="stylesheet" href="<?= h(css_adresse()) ?>"></head>
<body>
<main class="seite schmal"><p><?= th('logout.progress') ?></p></main>
<script>
(async () => {
  // Einstellungen und Entwürfe von layerling im Browser; der Offline-Cache (Cache API) bleibt.
  try {
    for (const key of Object.keys(localStorage)) if (key.startsWith("layerling")) localStorage.removeItem(key);
    sessionStorage.clear();
  } catch (e) {}
  try {
    if (indexedDB.databases) {
      for (const db of await indexedDB.databases()) if (db.name) indexedDB.deleteDatabase(db.name);
    }
  } catch (e) {}
  location.replace(<?= json_encode(KURS_APP_PFAD) ?>);
})();
</script>
</body>
</html>
