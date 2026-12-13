<?php
// Anmeldung: Teilnehmende mit Klassencode und Spitzname, Lehrkräfte mit Benutzername und Passwort.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/layout.php';

$anzahlLehrer = (int) db()->query('SELECT COUNT(*) FROM lehrer')->fetchColumn();
if ($anzahlLehrer === 0) {
    umleiten('einrichten.php');
}

$wer = angemeldet();
if ($wer !== null && $wer['rolle'] === 'lehrer') {
    umleiten('lehrer.php');
}
if ($wer !== null) {
    // Startseite der Teilnehmenden: von hier geht es zu layerling, und hier meldet man sich ab.
    kopf('Start', $wer, 'schmal');
    ?>
<h1>Hallo <?= h($wer['anzeige']) ?>!</h1>
<div class="karte">
  <p>Du bist in der Klasse <strong><?= h($wer['klasse']) ?></strong> angemeldet. Deine Entwürfe findest du in layerling im Tab „Server“.</p>
  <a class="knopf haupt gross" href="<?= KURS_APP_PFAD ?>weiter.php">layerling öffnen</a>
</div>
<div class="hinweis" style="margin-top: 16px">
  <strong>Am Ende des Kurses:</strong> Hierher zurück (<code><?= h(($_SERVER['HTTP_HOST'] ?? '') . KURS_APP_PFAD) ?></code>)
  und oben rechts <strong>Abmelden</strong>. Dann sieht niemand nach dir an diesem Rechner deine Entwürfe.
</div>
<?php
    fuss();
    exit;
}

$alsLehrer = ($_GET['als'] ?? $_POST['als'] ?? '') === 'lehrer';
$fehler = null;
$code = '';
$spitzname = '';
$benutzername = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_pruefen();
    $gesperrt = 'Zu viele Versuche. Bitte in zehn Minuten noch einmal.';
    if ($alsLehrer) {
        $benutzername = trim((string) ($_POST['benutzername'] ?? ''));
        $passwort = (string) ($_POST['passwort'] ?? '');
        $sperre = sperr_schluessel('lehrer', $benutzername);
        if (zu_viele_versuche($sperre, 10)) {
            $fehler = $gesperrt;
        } else {
            $stmt = db()->prepare('SELECT id, passwort_hash FROM lehrer WHERE benutzername = ?');
            $stmt->execute([$benutzername]);
            $lehrer = $stmt->fetch();
            if ($lehrer && password_verify($passwort, $lehrer['passwort_hash'])) {
                anmelden('lehrer', (int) $lehrer['id']);
                umleiten('lehrer.php');
            }
            fehlversuch_merken($sperre);
            $fehler = 'Benutzername oder Passwort stimmt nicht.';
        }
    } else {
        $code = code_normalisieren((string) ($_POST['code'] ?? ''));
        $spitzname = trim(preg_replace('/\s+/u', ' ', (string) ($_POST['spitzname'] ?? '')) ?? '');
        $stmt = db()->prepare('SELECT id, code, selbst_beitreten FROM klasse WHERE code = ? AND aktiv = 1');
        $stmt->execute([$code]);
        $klasse = $stmt->fetch();
        [$sperre, $grenze] = $klasse ? [sperr_schluessel('klasse', $klasse['code']), 40] : [sperr_schluessel('code'), 20];
        if (zu_viele_versuche($sperre, $grenze)) {
            $fehler = $gesperrt;
            $klasse = false;
        }
        $teilnehmer = null;
        if ($klasse) {
            $stmt = db()->prepare('SELECT id FROM teilnehmer WHERE klasse_id = ? AND spitzname = ? COLLATE NOCASE');
            $stmt->execute([$klasse['id'], $spitzname]);
            $teilnehmer = $stmt->fetch() ?: null;
            if ($teilnehmer === null && (int) $klasse['selbst_beitreten'] === 1) {
                $problem = spitzname_problem($spitzname);
                if ($problem !== null) {
                    $fehler = $problem;
                } else {
                    $teilnehmer = teilnehmer_anlegen((int) $klasse['id'], $klasse['code'], $spitzname);
                }
            }
        }
        if ($teilnehmer !== null) {
            db()->prepare("UPDATE teilnehmer SET zuletzt = datetime('now') WHERE id = ?")->execute([$teilnehmer['id']]);
            anmelden('teilnehmer', (int) $teilnehmer['id']);
            umleiten('weiter.php');
        }
        if ($fehler === null) {
            fehlversuch_merken($sperre);
            $fehler = 'Klassencode oder Spitzname stimmt nicht. Frag deine Kursleitung.';
        }
    }
}

kopf('Anmelden', null, 'schmal');
?>
<h1>Anmelden</h1>
<nav class="reiter">
  <a href="?" class="<?= $alsLehrer ? '' : 'aktiv' ?>">Teilnehmen</a>
  <a href="?als=lehrer" class="<?= $alsLehrer ? 'aktiv' : '' ?>">Kursleitung</a>
</nav>
<?php if ($fehler !== null): ?>
<div class="hinweis fehler"><?= h($fehler) ?></div>
<?php endif; ?>
<form method="post" class="karte">
  <?= csrf_feld() ?>
<?php if ($alsLehrer): ?>
  <input type="hidden" name="als" value="lehrer">
  <label for="benutzername">Benutzername</label>
  <input type="text" id="benutzername" name="benutzername" value="<?= h($benutzername) ?>" autocomplete="username" required autofocus>
  <label for="passwort">Passwort</label>
  <input type="password" id="passwort" name="passwort" autocomplete="current-password" required>
<?php else: ?>
  <label for="code">Klassencode</label>
  <input type="text" id="code" name="code" class="code" value="<?= h($code) ?>" maxlength="12" autocomplete="off" autocapitalize="characters" spellcheck="false" required autofocus>
  <label for="spitzname">Spitzname</label>
  <input type="text" id="spitzname" name="spitzname" value="<?= h($spitzname) ?>" maxlength="24" autocomplete="nickname" required>
  <p class="gedaempft">Den Code und deinen Spitznamen bekommst du von der Kursleitung.</p>
<?php endif; ?>
  <button class="knopf haupt gross">Anmelden</button>
</form>
<?php
fuss();
