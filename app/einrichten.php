<?php
// Erste Lehrkraft anlegen. Geht nur, solange es noch keine gibt.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/layout.php';

if ((int) db()->query('SELECT COUNT(*) FROM lehrer')->fetchColumn() > 0) {
    umleiten('');
}

// Schutz bis zur Einrichtung: Auf dem Server steht in lib/config.local.php ein Einmal-Schlüssel, ohne
// den niemand das erste Konto anlegen kann. Ohne Schlüssel in der Konfiguration nur vom eigenen Rechner aus.
$schluessel = (string) ($_POST['schluessel'] ?? $_GET['schluessel'] ?? '');
$erlaubt = defined('KURS_EINRICHT_SCHLUESSEL') && KURS_EINRICHT_SCHLUESSEL !== ''
    ? hash_equals(KURS_EINRICHT_SCHLUESSEL, $schluessel)
    : in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
if (!$erlaubt) {
    http_response_code(403);
    kopf('Einrichten', null, 'schmal');
    echo '<h1>Noch nicht eingerichtet</h1><div class="hinweis">Die Kurswerkstatt wird gerade eingerichtet. '
        . 'Bitte später noch einmal versuchen.</div>';
    fuss();
    exit;
}

$fehler = null;
$name = '';
$benutzername = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_pruefen();
    $name = trim((string) ($_POST['name'] ?? ''));
    $benutzername = trim((string) ($_POST['benutzername'] ?? ''));
    $passwort = (string) ($_POST['passwort'] ?? '');
    $wiederholung = (string) ($_POST['wiederholung'] ?? '');
    if ($name === '' || zeichen($name) > 60) {
        $fehler = 'Bitte einen Namen angeben (bis 60 Zeichen).';
    } elseif (!preg_match('/^[a-zA-Z0-9._-]{3,30}$/', $benutzername)) {
        $fehler = 'Der Benutzername braucht 3 bis 30 Zeichen: Buchstaben ohne Umlaute, Ziffern, Punkt, Bindestrich, Unterstrich.';
    } elseif (zeichen($passwort) < 10) {
        $fehler = 'Das Passwort braucht mindestens 10 Zeichen.';
    } elseif ($passwort !== $wiederholung) {
        $fehler = 'Die beiden Passwörter stimmen nicht überein.';
    } else {
        db()->prepare('INSERT INTO lehrer (name, benutzername, kennung, passwort_hash) VALUES (?, ?, ?, ?)')
            ->execute([$name, $benutzername, 'lehrer-' . kennung_teil($benutzername), password_hash($passwort, PASSWORD_DEFAULT)]);
        anmelden('lehrer', (int) db()->lastInsertId());
        meldung('Willkommen! Lege jetzt deine erste Klasse an.');
        umleiten('lehrer.php');
    }
}

kopf('Einrichten', null, 'schmal');
?>
<h1>Kurswerkstatt einrichten</h1>
<p>Noch gibt es keine Kursleitung. Lege hier dein Konto an.</p>
<?php if ($fehler !== null): ?>
<div class="hinweis fehler"><?= h($fehler) ?></div>
<?php endif; ?>
<form method="post" class="karte">
  <?= csrf_feld() ?>
  <input type="hidden" name="schluessel" value="<?= h($schluessel) ?>">
  <label for="name">Name (wird angezeigt)</label>
  <input type="text" id="name" name="name" value="<?= h($name) ?>" maxlength="60" required autofocus>
  <label for="benutzername">Benutzername</label>
  <input type="text" id="benutzername" name="benutzername" value="<?= h($benutzername) ?>" maxlength="30" autocomplete="username" required>
  <label for="passwort">Passwort (mindestens 10 Zeichen)</label>
  <input type="password" id="passwort" name="passwort" autocomplete="new-password" required>
  <label for="wiederholung">Passwort wiederholen</label>
  <input type="password" id="wiederholung" name="wiederholung" autocomplete="new-password" required>
  <button class="knopf haupt gross">Konto anlegen</button>
</form>
<?php
fuss();
