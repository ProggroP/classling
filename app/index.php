<?php
// Login: participants with class code and nickname, teachers with user name and password.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/layout.php';
require_once dirname(__DIR__, 2) . '/lib/designs.php';
require_once dirname(__DIR__, 2) . '/lib/material.php';
require_once dirname(__DIR__, 2) . '/lib/termine.php';

$anzahlLehrer = (int) db()->query('SELECT COUNT(*) FROM lehrer')->fetchColumn();
if ($anzahlLehrer === 0) {
    umleiten('setup.php');
}

$wer = angemeldet();
if ($wer !== null && $wer['rolle'] === 'lehrer') {
    umleiten('teacher.php');
}
if ($wer !== null) {
    // Participants' start page: from here they go to layerling, change their nickname and log out.
    faellige_vorlagen_verteilen($wer['klasse_id']);
    $fehler = null;
    $neuerName = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aktion'] ?? '') === 'umbenennen') {
        csrf_pruefen();
        $neuerName = spitzname_bereinigen((string) ($_POST['spitzname'] ?? ''));
        if ($neuerName === $wer['anzeige']) {
            umleiten('');
        }
        $fehler = spitzname_aendern($wer['id'], $wer['klasse_id'], $neuerName);
        if ($fehler === null) {
            meldung(t('student.renamed', ['name' => $neuerName]));
            umleiten('');
        }
    }
    kopf(t('student.title'), $wer, 'schmal');
    ?>
<h1><?= th('student.hello', ['name' => $wer['anzeige']]) ?></h1>
<div class="karte">
  <p><?= th('student.intro', ['class' => $wer['klasse']]) ?></p>
  <a class="knopf haupt gross" href="<?= KURS_APP_PFAD ?>open.php"><?= th('nav.open_layerling') ?></a>
</div>
<?php $liste = array_slice(entwuerfe_in(benutzer_ordner($wer['kennung'])), 0, 24); if ($liste): ?>
<h2><?= th('student.designs') ?></h2>
<div class="kacheln">
  <?php foreach ($liste as $e): ?>
  <?= kachel($e, $e['vorschau'] ? store_adresse(null, $e, true) : null, editor_adresse(null, $e),
      h(wann($e['geaendert'])) . ($e['unterordner'] !== '' ? ' · ' . h($e['unterordner']) : ''), t('class.open', ['name' => $e['name']])) ?>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php $kommend = array_slice(kommende_termine($wer['klasse_id']), 0, 5); if ($kommend): ?>
<h2 id="dates"><?= th('dates.student_heading') ?></h2>
<div class="karte">
  <ul class="termin-liste">
    <?php foreach ($kommend as $t): ?>
    <li><?= h(termin_text($t)) ?></li>
    <?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>
<?php $material = material_sichtbar($wer['klasse_id']); if ($material): ?>
<h2 id="material"><?= th('material.heading') ?></h2>
<div class="karte">
  <table class="material">
    <?php foreach ($material as $m): ?>
    <tr>
      <td><a href="<?= h(material_adresse($wer['klasse_id'], $m['datei'])) ?>"><?= h($m['datei']) ?></a></td>
      <td class="gedaempft"><?= h(groesse_text($m['groesse'])) ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
</div>
<?php endif; ?>
<div class="hinweis" style="margin-top: 16px"><?= th('student.logout_hint', ['address' => ($_SERVER['HTTP_HOST'] ?? '') . KURS_APP_PFAD]) ?></div>
<details class="karte aufklapper"<?= $fehler !== null ? ' open' : '' ?>>
  <summary><?= th('student.rename') ?></summary>
  <?php if ($fehler !== null): ?>
  <div class="hinweis fehler"><?= h($fehler) ?></div>
  <?php endif; ?>
  <form method="post">
    <?= csrf_feld() ?>
    <input type="hidden" name="aktion" value="umbenennen">
    <label for="spitzname"><?= th('student.rename_label') ?></label>
    <div class="zeile">
      <input type="text" id="spitzname" name="spitzname" value="<?= h($neuerName !== '' ? $neuerName : $wer['anzeige']) ?>" maxlength="24" required>
      <button class="knopf"><?= th('student.rename_button') ?></button>
    </div>
    <p class="gedaempft"><?= th('student.rename_hint') ?></p>
  </form>
</details>
<?php
    fuss();
    exit;
}

$alsLehrer = ($_GET['als'] ?? $_POST['als'] ?? '') === 'lehrer';
$fehler = null;
// A slip or link may bring the class code along (?code=…); it is only filled into the field.
$code = code_normalisieren((string) ($_GET['code'] ?? ''));
$spitzname = '';
$benutzername = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_pruefen();
    $gesperrt = t('login.too_many');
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
                umleiten('teacher.php');
            }
            fehlversuch_merken($sperre);
            $fehler = t('login.teacher_wrong');
        }
    } else {
        $code = code_normalisieren((string) ($_POST['code'] ?? ''));
        $spitzname = spitzname_bereinigen((string) ($_POST['spitzname'] ?? ''));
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
            umleiten('open.php');
        }
        if ($fehler === null) {
            fehlversuch_merken($sperre);
            $fehler = t('login.student_wrong');
        }
    }
}

kopf(t('login.title'), null, 'schmal');
?>
<h1><?= th('login.title') ?></h1>
<nav class="reiter">
  <a href="?" class="<?= $alsLehrer ? '' : 'aktiv' ?>"><?= th('login.tab_student') ?></a>
  <a href="?als=lehrer" class="<?= $alsLehrer ? 'aktiv' : '' ?>"><?= th('login.tab_teacher') ?></a>
</nav>
<?php if ($fehler !== null): ?>
<div class="hinweis fehler"><?= h($fehler) ?></div>
<?php endif; ?>
<form method="post" class="karte">
  <?= csrf_feld() ?>
<?php if ($alsLehrer): ?>
  <input type="hidden" name="als" value="lehrer">
  <label for="benutzername"><?= th('login.username') ?></label>
  <input type="text" id="benutzername" name="benutzername" value="<?= h($benutzername) ?>" autocomplete="username" required autofocus>
  <label for="passwort"><?= th('login.password') ?></label>
  <input type="password" id="passwort" name="passwort" autocomplete="current-password" required>
<?php else: ?>
  <label for="code"><?= th('login.class_code') ?></label>
  <input type="text" id="code" name="code" class="code" value="<?= h($code) ?>" maxlength="12" autocomplete="off" autocapitalize="characters" spellcheck="false" required autofocus>
  <label for="spitzname"><?= th('login.nickname') ?></label>
  <input type="text" id="spitzname" name="spitzname" value="<?= h($spitzname) ?>" maxlength="24" autocomplete="nickname" required>
  <p class="gedaempft"><?= th('login.student_hint') ?></p>
<?php endif; ?>
  <button class="knopf haupt gross"><?= th('login.button') ?></button>
</form>
<?php
fuss();
