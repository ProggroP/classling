<?php
// Log out: end the session and clear layerling's storage in the browser. Otherwise, on a shared classroom
// computer, the next person would see in the "Browser" tab what the previous one left there.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/layout.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    umleiten('');
}
csrf_pruefen();
abmelden();

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
// No Clear-Site-Data: "storage" would also remove the service worker with its offline cache (almost 1000
// files), and every login in the classroom would load everything again.
?><!DOCTYPE html>
<html lang="<?= h(sprache()) ?>">
<head><meta charset="utf-8"><title><?= th('logout.title') ?></title><link rel="stylesheet" href="<?= h(css_adresse()) ?>"></head>
<body>
<main class="seite schmal"><p><?= th('logout.progress') ?></p></main>
<script>
(async () => {
  // layerling's settings and designs in the browser; the offline cache (Cache API) stays.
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
