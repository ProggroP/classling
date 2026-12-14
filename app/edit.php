<?php
// Editor page: layerling framed under a slim classling bar, opened straight at one design.
// Uses layerling's embedding messages (docs/EMBEDDING.md, "Opening and saving for a listed host"):
// layerling:open with the design's path, layerling:saved for the "saved" note in the bar.
// Our store.php lists this address in LAYERLING_EMBED_HOST_ORIGINS. Without it (older layerling or switched
// off) layerling answers without features; then the bar says to pick the design in the server tab.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/layout.php';
require_once dirname(__DIR__, 2) . '/lib/designs.php';

$wer = angemeldet();
if ($wer === null) {
    umleiten('');
}

$pfad = (string) ($_GET['path'] ?? '');
$pfadOk = oeffnen_pfad_ok($pfad);
$name = $pfadOk ? (string) preg_replace('/\.lyl$/i', '', basename($pfad)) : '';

// A teacher opens a participant's design through ".users/<kennung>/…": show the nickname with it.
$von = null;
if ($pfadOk && $wer['rolle'] === 'lehrer' && preg_match('~^\.users/([^/]+)/~', $pfad, $m)) {
    $stmt = db()->prepare('SELECT spitzname FROM teilnehmer WHERE kennung = ?');
    $stmt->execute([$m[1]]);
    $von = $stmt->fetchColumn() ?: null;
}

// Back to where the link was: a class page of a teacher, otherwise the start page of the role.
$zurueck = KURS_APP_PFAD . ($wer['rolle'] === 'lehrer' ? 'teacher.php' : '');
$back = (string) ($_GET['back'] ?? '');
if ($wer['rolle'] === 'lehrer' && preg_match('/^class\.php\?id=\d+$/', $back)) {
    $zurueck = KURS_APP_PFAD . $back;
}

sitzung_starten();
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
$titel = $name !== '' ? ($von !== null ? $von . ': ' . $name : $name) : t('edit.title');
?><!DOCTYPE html>
<html lang="<?= h(sprache()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($titel) ?> – <?= KURS_NAME ?></title>
<link rel="stylesheet" href="<?= h(css_adresse()) ?>">
</head>
<body class="editor-seite">
<header class="editor-leiste">
  <a class="knopf leise" href="<?= h($zurueck) ?>">← <?= KURS_NAME ?></a>
  <span class="editor-name"><?= h($titel) ?></span>
  <span class="editor-status" id="status" role="status" aria-live="polite"></span>
  <span class="editor-wer"><?= h($wer['anzeige']) ?></span>
  <form method="post" action="<?= KURS_APP_PFAD ?>logout.php"><?= csrf_feld() ?><button class="knopf"><?= th('nav.logout') ?></button></form>
</header>
<?php if (!$pfadOk): ?>
<main class="seite schmal"><div class="hinweis fehler"><?= th('edit.bad_path') ?></div>
<p><a href="<?= h($zurueck) ?>">← <?= KURS_NAME ?></a></p></main>
<?php else: ?>
<iframe id="editor" class="editor-rahmen" title="layerling"></iframe>
<script>
<?= layerling_vorbereiten_js() ?>

(function () {
  var pfad = <?= json_encode($pfad, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  var texte = <?= json_encode([
      'saved' => t('edit.saved', ['time' => '{time}']),
      'notEnabled' => t('edit.not_enabled'),
  ], JSON_UNESCAPED_UNICODE) ?>;
  // layerling sits at the root of this address, so its messages come from our own origin.
  var herkunft = location.origin;
  var rahmen = document.getElementById("editor");
  var status = document.getElementById("status");
  // layerling takes one layerling:open at a time and drops a second one while the first is loading:
  // open once per page, even when layerling introduces itself again (e.g. after reloading itself).
  var geoeffnet = false;

  function melden(text, fehler) {
    status.textContent = text;
    status.classList.toggle("fehler", !!fehler);
  }

  function uhrzeit() {
    return new Date().toLocaleTimeString(document.documentElement.lang || undefined, { hour: "2-digit", minute: "2-digit" });
  }

  // "Send to classling" in layerling's export window: hand the file over as an ordinary download.
  function herunterladen(m) {
    if (typeof m.fileName !== "string" || !(m.data instanceof ArrayBuffer)) return;
    var name = m.fileName.replace(/[\\/:*?"<>|\x00-\x1f]/g, "_").slice(0, 200) || "export";
    var adresse = URL.createObjectURL(new Blob([m.data], { type: typeof m.mediaType === "string" ? m.mediaType : "application/octet-stream" }));
    var a = document.createElement("a");
    a.href = adresse;
    a.download = name;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(function () { URL.revokeObjectURL(adresse); }, 60000);
  }

  window.addEventListener("message", function (event) {
    if (event.source !== rahmen.contentWindow || event.origin !== herkunft) return;
    var m = event.data;
    if (!m || typeof m !== "object" || m.version !== 1 || typeof m.type !== "string") return;
    if (m.type === "layerling:hello") {
      rahmen.contentWindow.postMessage({ type: "layerling:host", version: 1, name: "classling" }, herkunft);
    } else if (m.type === "layerling:ready") {
      var kann = Array.isArray(m.features) && m.features.indexOf("open") !== -1;
      if (!kann) {
        melden(texte.notEnabled, true);
      } else if (!geoeffnet) {
        geoeffnet = true;
        melden("", false);
        rahmen.contentWindow.postMessage({ type: "layerling:open", version: 1, path: pfad }, herkunft);
      }
    } else if (m.type === "layerling:saved") {
      melden(texte.saved.replace("{time}", uhrzeit()), false);
    } else if (m.type === "layerling:file") {
      herunterladen(m);
    }
  });

  // Load layerling only now: the listener is in place for its hello, and localStorage is prepared.
  rahmen.src = "/";
})();
</script>
<?php endif; ?>
</body>
</html>
