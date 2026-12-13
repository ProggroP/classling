<?php
// Anmeldestreifen einer Klasse zum Ausdrucken: mehrere Teilnehmende untereinander auf einem Blatt,
// getrennt durch Schnittlinien. Die Kursleitung schneidet sie aus und verteilt sie.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/layout.php';

$wer = lehrer_pflicht();

$stmt = db()->prepare('SELECT * FROM klasse WHERE id = ? AND lehrer_id = ?');
$stmt->execute([(int) ($_GET['id'] ?? 0), $wer['id']]);
$klasse = $stmt->fetch();
if (!$klasse) {
    http_response_code(404);
    exit(t('error.no_class'));
}

$stmt = db()->prepare('SELECT spitzname FROM teilnehmer WHERE klasse_id = ? ORDER BY spitzname COLLATE NOCASE');
$stmt->execute([$klasse['id']]);
$namen = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Adresse, die auf dem Streifen steht: ohne https://, damit sie kurz bleibt und sich leicht abtippen lässt.
$host = KURS_ADRESSE !== '' ? KURS_ADRESSE : (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
$adresse = $host . rtrim(KURS_APP_PFAD, '/');

sitzung_starten();
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
?><!DOCTYPE html>
<html lang="<?= h(sprache()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= th('print.title') ?> – <?= h($klasse['name']) ?></title>
<link rel="stylesheet" href="<?= h(css_adresse()) ?>">
</head>
<body class="druck">
<div class="druck-leiste">
  <a class="knopf" href="<?= KURS_APP_PFAD ?>teacher.php#class-<?= (int) $klasse['id'] ?>"><?= th('print.back') ?></a>
  <button class="knopf haupt" onclick="window.print()"><?= th('print.button') ?></button>
  <span class="gedaempft"><?= th('print.hint', ['n' => count($namen)]) ?></span>
</div>
<main class="streifen-blatt">
  <?php if (!$namen): ?>
  <p class="gedaempft"><?= th('class.nobody') ?></p>
  <?php endif; ?>
  <?php foreach ($namen as $name): ?>
  <section class="streifen">
    <div class="streifen-kopf">
      <span class="streifen-app"><?= KURS_NAME ?></span>
      <span class="streifen-adresse"><?= h($adresse) ?></span>
      <span class="streifen-klasse"><?= h($klasse['name']) ?></span>
    </div>
    <div class="streifen-feld">
      <span class="streifen-etikett"><?= th('login.class_code') ?></span>
      <span class="streifen-code"><?= h($klasse['code']) ?></span>
    </div>
    <div class="streifen-feld">
      <span class="streifen-etikett"><?= th('login.nickname') ?></span>
      <span class="streifen-name"><?= h($name) ?></span>
    </div>
  </section>
  <?php endforeach; ?>
</main>
</body>
</html>
