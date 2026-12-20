<?php
// Shared page frame in the style of the layerling start page.
declare(strict_types=1);

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/version.php';

const KURS_NAME = 'classling';

function kopf(string $titel, ?array $wer = null, string $klasse = ''): void
{
    // Start the session before the first output, or PHP can no longer send the cookie (CSRF field in forms).
    sitzung_starten();
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    $basis = KURS_APP_PFAD;
    $rtl = in_array(sprache(), ['ar', 'he', 'fa'], true);
    ?><!DOCTYPE html>
<html lang="<?= h(sprache()) ?>"<?= $rtl ? ' dir="rtl"' : '' ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($titel) ?> – <?= KURS_NAME ?></title>
<link rel="stylesheet" href="<?= h(css_adresse()) ?>">
<?php if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'): ?>
<script>
// This page answers a form (e.g. a mistyped login). Turn its history entry into a plain GET of the same
// address, so that the Back button from layerling later reloads the page instead of showing Firefox's
// "Document Expired" (pages are no-store, so the browser would have to send the form again).
history.replaceState(null, "", location.href);
</script>
<?php endif; ?>
</head>
<body>
<header class="topbar">
  <a class="brand" href="<?= $basis ?>">
    <span class="brand-mark" aria-hidden="true">✎</span>
    <span>
      <span class="brand-name"><?= KURS_NAME ?></span>
      <span class="brand-tagline"><?= th('brand.tagline') ?></span>
    </span>
  </a>
  <?php if ($wer !== null): ?>
  <div class="topbar-actions">
    <span><?= h($wer['anzeige']) ?><?= isset($wer['klasse']) ? ' · ' . h($wer['klasse']) : '' ?></span>
    <form method="post" action="<?= $basis ?>logout.php"><?= csrf_feld() ?><button class="knopf"><?= th('nav.logout') ?></button></form>
  </div>
  <?php endif; ?>
</header>
<main class="seite <?= h($klasse) ?>">
<?php
    $m = meldung();
    if ($m !== null) {
        echo '<div class="hinweis ok">' . h($m) . '</div>';
    }
}

function fuss(): void
{
    ?>
<footer class="fuss">
  <?= sprachwahl() ?>
  <p><?= str_replace('{layerling}', '<a href="https://github.com/henmedia/layerling">layerling</a>', th('footer.credit', ['app' => KURS_NAME])) ?></p>
  <?php if (($versionen = build_versionen()) !== ''): ?><p class="versionen"><?= h($versionen) ?></p><?php endif; ?>
</footer>
</main>
</body>
</html>
<?php
}

/** Language picker; sends ?lang=xx to the current page, its other parameters stay. */
function sprachwahl(): string
{
    $liste = sprachen();
    if (count($liste) < 2) {
        return '';
    }
    $html = '<form method="get" class="sprachwahl"><label for="lang">' . th('footer.language') . '</label> ';
    foreach ($_GET as $name => $wert) {
        if ($name !== 'lang' && is_string($wert)) {
            $html .= '<input type="hidden" name="' . h((string) $name) . '" value="' . h($wert) . '">';
        }
    }
    $html .= '<select id="lang" name="lang" onchange="this.form.submit()">';
    foreach ($liste as $code => $name) {
        $html .= '<option value="' . h($code) . '"' . ($code === sprache() ? ' selected' : '') . ' lang="' . h($code) . '">' . h($name) . '</option>';
    }
    return $html . '</select> <noscript><button class="knopf">OK</button></noscript></form>';
}

/** Address of classling.css with a version, so that browsers and Cloudflare fetch the new file after an upload. */
function css_adresse(): string
{
    $datei = __DIR__ . '/../public' . KURS_APP_PFAD . 'classling.css';
    $echt = ($_SERVER['DOCUMENT_ROOT'] ?? '') . KURS_APP_PFAD . 'classling.css';
    $zeit = @filemtime(is_file($echt) ? $echt : $datei);
    return KURS_APP_PFAD . 'classling.css' . ($zeit ? '?v=' . $zeit : '');
}

/**
 * Script that prepares layerling in this browser before it starts: "new designs on the server", the language,
 * no install or storage prompts. The static export does not ask the server for defaults, hence localStorage.
 * Used by open.php and edit.php; same address, so the settings reach the framed editor too.
 */
function layerling_vorbereiten_js(): string
{
    // Pass the language on to layerling, if layerling knows it.
    $sprache = (string) json_encode(in_array(sprache(), LAYERLING_SPRACHEN, true) ? sprache() : null);
    // The layerling version this server runs (from the build), for the update check below.
    $version = (string) json_encode(build_version('layerling'));
    return <<<JS
try {
  localStorage.setItem("layerling.newDesignsOnServer", "1");
  // No welcome guide and no tablet hint on every start: in class the teacher explains, and on shared computers
  // every new browser profile would show them again. The guide stays reachable through layerling's footer.
  localStorage.setItem("layerling.welcomeHidden", "1");
  localStorage.setItem("layerling.tabletHintDismissed", "1");
  // No "a newer version of layerling is available": participants and teachers cannot update the server, it
  // follows by itself. layerling keeps the result of its check for an hour; we leave it the answer "you are
  // up to date" with every start. Only when the build named the version (vendor/LAYERLING_VERSION.txt).
  var version = {$version};
  if (version) {
    localStorage.setItem("layerling.updateCheck", JSON.stringify({
      timestamp: Date.now(), latestVersion: version,
      releaseUrl: "https://github.com/henmedia/layerling/releases"
    }));
  }
  // No "Install as app": the app would start without login and stay behind on classroom computers.
  localStorage.setItem("layerling.installHintDismissed", "1");
  // No "keep data persistently?" prompt in Firefox: the design that counts is on the server, the browser copy is
  // only a working copy, and on shared classroom computers nobody should be asked this.
  localStorage.setItem("layerling.persistentStorageAsked", "1");
  // Set the language only when it changed here or layerling has none yet (after logging out):
  // whoever picks another language in layerling itself keeps it.
  var sprache = {$sprache};
  if (sprache && (!localStorage.getItem("layerling.language") || localStorage.getItem("classling.layerlingLanguage") !== sprache)) {
    localStorage.setItem("layerling.language", sprache);
    localStorage.setItem("classling.layerlingLanguage", sprache);
  }
} catch (e) {}
JS;
}

/** A tile as on the layerling start page. */
function kachel(array $e, ?string $bild, ?string $link, string $unten, string $linkTitel = ''): string
{
    $titel = h($e['name']);
    $bildHtml = $bild !== null
        ? '<img src="' . h($bild) . '" alt="" loading="lazy">'
        : '<span class="kachel-leer">' . th('class.no_preview') . '</span>';
    $innen = '<span class="kachel-bild">' . $bildHtml . '</span><span class="kachel-name">' . $titel . '</span>'
        . '<span class="kachel-info">' . $unten . '</span>';
    return $link !== null
        ? '<a class="kachel" href="' . h($link) . '" title="' . h($linkTitel) . '">' . $innen . '</a>'
        : '<div class="kachel">' . $innen . '</div>';
}
