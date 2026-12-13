<?php
// Gemeinsamer Seitenrahmen im Stil der layerling-Startseite.
declare(strict_types=1);

require_once __DIR__ . '/sitzung.php';

const KURS_NAME = 'Kurswerkstatt';

function kopf(string $titel, ?array $wer = null, string $klasse = ''): void
{
    // Sitzung vor der ersten Ausgabe starten, sonst kann PHP das Cookie nicht mehr senden (CSRF-Feld im Formular).
    sitzung_starten();
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    $basis = KURS_APP_PFAD;
    ?><!DOCTYPE html>
<html lang="de">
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
      <span class="brand-tagline">3D-Modellieren im Kurs, mit layerling</span>
    </span>
  </a>
  <?php if ($wer !== null): ?>
  <div class="topbar-actions">
    <span><?= h($wer['anzeige']) ?><?= isset($wer['klasse']) ? ' · ' . h($wer['klasse']) : '' ?></span>
    <form method="post" action="<?= $basis ?>abmelden.php"><?= csrf_feld() ?><button class="knopf">Abmelden</button></form>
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
<p class="fuss">Modelliert wird mit <a href="https://github.com/henmedia/layerling">layerling</a> (AGPL-3.0, Quellcode auf GitHub).</p>
</main>
</body>
</html>
<?php
}

/** Adresse der kurs.css mit Version, damit Browser und Cloudflare nach einem Upload die neue Datei holen. */
function css_adresse(): string
{
    $datei = __DIR__ . '/../public' . KURS_APP_PFAD . 'kurs.css';
    $echt = ($_SERVER['DOCUMENT_ROOT'] ?? '') . KURS_APP_PFAD . 'kurs.css';
    $zeit = @filemtime(is_file($echt) ? $echt : $datei);
    return KURS_APP_PFAD . 'kurs.css' . ($zeit ? '?v=' . $zeit : '');
}
