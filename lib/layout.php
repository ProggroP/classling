<?php
// Gemeinsamer Seitenrahmen im Stil der layerling-Startseite.
declare(strict_types=1);

require_once __DIR__ . '/session.php';

const KURS_NAME = 'classling';

function kopf(string $titel, ?array $wer = null, string $klasse = ''): void
{
    // Sitzung vor der ersten Ausgabe starten, sonst kann PHP das Cookie nicht mehr senden (CSRF-Feld im Formular).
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
</footer>
</main>
</body>
</html>
<?php
}

/** Auswahlfeld für die Sprache; schickt ?lang=xx an die aktuelle Seite, ihre übrigen Parameter bleiben. */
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

/** Adresse der classling.css mit Version, damit Browser und Cloudflare nach einem Upload die neue Datei holen. */
function css_adresse(): string
{
    $datei = __DIR__ . '/../public' . KURS_APP_PFAD . 'classling.css';
    $echt = ($_SERVER['DOCUMENT_ROOT'] ?? '') . KURS_APP_PFAD . 'classling.css';
    $zeit = @filemtime(is_file($echt) ? $echt : $datei);
    return KURS_APP_PFAD . 'classling.css' . ($zeit ? '?v=' . $zeit : '');
}
