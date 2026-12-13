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
    kopf(t('setup.title'), null, 'schmal');
    echo '<h1>' . th('setup.locked_heading') . '</h1><div class="hinweis">' . th('setup.locked_text', ['app' => KURS_NAME]) . '</div>';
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
        $fehler = t('setup.name_invalid');
    } elseif (!preg_match('/^[a-zA-Z0-9._-]{3,30}$/', $benutzername)) {
        $fehler = t('setup.username_invalid');
    } elseif (zeichen($passwort) < 10) {
        $fehler = t('setup.password_short');
    } elseif ($passwort !== $wiederholung) {
        $fehler = t('setup.password_mismatch');
    } else {
        db()->prepare('INSERT INTO lehrer (name, benutzername, kennung, passwort_hash) VALUES (?, ?, ?, ?)')
            ->execute([$name, $benutzername, 'lehrer-' . kennung_teil($benutzername), password_hash($passwort, PASSWORD_DEFAULT)]);
        anmelden('lehrer', (int) db()->lastInsertId());
        meldung(t('setup.welcome'));
        umleiten('teacher.php');
    }
}

kopf(t('setup.title'), null, 'schmal');
?>
<h1><?= th('setup.heading', ['app' => KURS_NAME]) ?></h1>
<p><?= th('setup.intro') ?></p>
<?php if ($fehler !== null): ?>
<div class="hinweis fehler"><?= h($fehler) ?></div>
<?php endif; ?>
<form method="post" class="karte">
  <?= csrf_feld() ?>
  <input type="hidden" name="schluessel" value="<?= h($schluessel) ?>">
  <label for="name"><?= th('setup.name') ?></label>
  <input type="text" id="name" name="name" value="<?= h($name) ?>" maxlength="60" required autofocus>
  <label for="benutzername"><?= th('login.username') ?></label>
  <input type="text" id="benutzername" name="benutzername" value="<?= h($benutzername) ?>" maxlength="30" autocomplete="username" required>
  <label for="passwort"><?= th('setup.password') ?></label>
  <input type="password" id="passwort" name="passwort" autocomplete="new-password" required>
  <label for="wiederholung"><?= th('setup.password_repeat') ?></label>
  <input type="password" id="wiederholung" name="wiederholung" autocomplete="new-password" required>
  <button class="knopf haupt gross"><?= th('setup.button') ?></button>
</form>
<?php
fuss();
