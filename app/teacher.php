<?php
// Teachers: create classes, manage codes, add and rename participants.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/layout.php';
require_once dirname(__DIR__, 2) . '/lib/designs.php';
require_once dirname(__DIR__, 2) . '/lib/material.php';
require_once dirname(__DIR__, 2) . '/lib/profil.php';

$wer = lehrer_pflicht();
$fehler = null;
$fehlerKlasse = null;

/** A class of the logged-in teacher, or stop. */
function eigene_klasse(int $lehrerId, int $klasseId): array
{
    $stmt = db()->prepare('SELECT * FROM klasse WHERE id = ? AND lehrer_id = ?');
    $stmt->execute([$klasseId, $lehrerId]);
    $k = $stmt->fetch();
    if (!$k) {
        http_response_code(404);
        exit(t('error.no_class'));
    }
    return $k;
}

/** Confirmation question for onsubmit, safe as a JavaScript string inside an HTML attribute. */
function rueckfrage(string $text): string
{
    return 'return confirm(' . h((string) json_encode($text, JSON_UNESCAPED_UNICODE)) . ')';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_pruefen();
    $aktion = (string) ($_POST['aktion'] ?? '');
    $klasseId = (int) ($_POST['klasse'] ?? 0);

    switch ($aktion) {
        case 'klasse_neu':
            $name = trim((string) ($_POST['name'] ?? ''));
            if ($name === '' || zeichen($name) > 60) {
                $fehler = t('teacher.class_name_invalid');
                break;
            }
            $code = neuer_klassencode();
            db()->prepare('INSERT INTO klasse (lehrer_id, name, code, selbst_beitreten, sprache) VALUES (?, ?, ?, ?, ?)')
                ->execute([$wer['id'], $name, $code, isset($_POST['selbst']) ? 1 : 0, sprache()]);
            meldung(t('teacher.class_created', ['name' => $name, 'code' => $code]));
            umleiten('teacher.php#class-' . db()->lastInsertId());

        case 'klasse_umbenennen':
            $k = eigene_klasse($wer['id'], $klasseId);
            $name = trim(preg_replace('/\s+/u', ' ', (string) ($_POST['name'] ?? '')) ?? '');
            if ($name === '' || zeichen($name) > 60) {
                $fehler = t('teacher.class_name_invalid');
                $fehlerKlasse = (int) $k['id'];
                break;
            }
            if ($name !== $k['name']) {
                db()->prepare('UPDATE klasse SET name = ? WHERE id = ?')->execute([$name, $k['id']]);
                kennungen_auffrischen((int) $k['id']);
                meldung(t('teacher.class_renamed', ['old' => $k['name'], 'new' => $name]));
            }
            umleiten('teacher.php#class-' . $k['id']);

        case 'teilnehmer_neu':
            $k = eigene_klasse($wer['id'], $klasseId);
            $namen = preg_split('/[\r\n,;]+/', (string) ($_POST['namen'] ?? '')) ?: [];
            $neu = [];
            $probleme = [];
            foreach ($namen as $roh) {
                $spitzname = spitzname_bereinigen($roh);
                if ($spitzname === '') {
                    continue;
                }
                $problem = spitzname_problem($spitzname);
                if ($problem !== null) {
                    $probleme[] = t('teacher.name_problem', ['name' => $spitzname, 'problem' => $problem]);
                    continue;
                }
                $stmt = db()->prepare('SELECT 1 FROM teilnehmer WHERE klasse_id = ? AND spitzname = ? COLLATE NOCASE');
                $stmt->execute([$k['id'], $spitzname]);
                if ($stmt->fetchColumn()) {
                    $probleme[] = t('nickname.taken', ['name' => $spitzname]);
                    continue;
                }
                teilnehmer_anlegen((int) $k['id'], $k['code'], $spitzname);
                $neu[] = $spitzname;
            }
            if ($probleme) {
                $fehler = implode(' ', $probleme);
                if ($neu) {
                    $fehler = t('teacher.added_partly', ['names' => implode(', ', $neu), 'problems' => $fehler]);
                }
                $fehlerKlasse = (int) $k['id'];
                break;
            }
            meldung($neu ? t('teacher.added', ['names' => implode(', ', $neu)]) : t('teacher.added_none'));
            umleiten('teacher.php#class-' . $k['id']);

        case 'teilnehmer_umbenennen':
            $k = eigene_klasse($wer['id'], $klasseId);
            $stmt = db()->prepare('SELECT spitzname FROM teilnehmer WHERE id = ? AND klasse_id = ?');
            $stmt->execute([(int) ($_POST['teilnehmer'] ?? 0), $k['id']]);
            $alt = $stmt->fetchColumn();
            if ($alt === false) {
                umleiten('teacher.php#class-' . $k['id']);
            }
            $neuName = spitzname_bereinigen((string) ($_POST['spitzname'] ?? ''));
            $fehler = $neuName === $alt ? null : spitzname_aendern((int) $_POST['teilnehmer'], (int) $k['id'], $neuName);
            if ($fehler !== null) {
                $fehlerKlasse = (int) $k['id'];
                break;
            }
            if ($neuName !== $alt) {
                meldung(t('teacher.renamed', ['old' => $alt, 'new' => $neuName]));
            }
            umleiten('teacher.php#class-' . $k['id']);

        case 'teilnehmer_weg':
            $k = eigene_klasse($wer['id'], $klasseId);
            $stmt = db()->prepare('SELECT spitzname FROM teilnehmer WHERE id = ? AND klasse_id = ?');
            $stmt->execute([(int) ($_POST['teilnehmer'] ?? 0), $k['id']]);
            $spitzname = $stmt->fetchColumn();
            if ($spitzname !== false) {
                db()->prepare('DELETE FROM teilnehmer WHERE id = ? AND klasse_id = ?')
                    ->execute([(int) $_POST['teilnehmer'], $k['id']]);
                meldung(t('teacher.removed', ['name' => $spitzname]));
            }
            umleiten('teacher.php#class-' . $k['id']);

        case 'aktiv':
            $k = eigene_klasse($wer['id'], $klasseId);
            db()->prepare('UPDATE klasse SET aktiv = 1 - aktiv WHERE id = ?')->execute([$k['id']]);
            meldung(t($k['aktiv'] ? 'teacher.paused' : 'teacher.reopened', ['name' => $k['name']]));
            umleiten('teacher.php#class-' . $k['id']);

        case 'selbst':
            $k = eigene_klasse($wer['id'], $klasseId);
            db()->prepare('UPDATE klasse SET selbst_beitreten = 1 - selbst_beitreten WHERE id = ?')->execute([$k['id']]);
            umleiten('teacher.php#class-' . $k['id']);

        case 'sprache':
            $k = eigene_klasse($wer['id'], $klasseId);
            $code = (string) ($_POST['sprache'] ?? '');
            if (isset(sprachen()[$code])) {
                db()->prepare('UPDATE klasse SET sprache = ? WHERE id = ?')->execute([$code, $k['id']]);
                meldung(t('teacher.language_set', ['name' => $k['name'], 'language' => sprachen()[$code]]));
            }
            umleiten('teacher.php#class-' . $k['id']);

        case 'editor':
            $k = eigene_klasse($wer['id'], $klasseId);
            $modus = (string) ($_POST['editor_modus'] ?? '');
            $extra = isset($_POST['editor_extra']) ? profil_extra_pruefen((string) $_POST['editor_extra']) : $k['editor_extra'];
            if (!in_array($modus, EDITOR_MODI, true)) {
                $modus = $k['editor_modus'];
            }
            if (is_array($extra)) {
                $fehler = $extra[0];
                $fehlerKlasse = (int) $k['id'];
                break;
            }
            db()->prepare('UPDATE klasse SET editor_modus = ?, editor_extra = ? WHERE id = ?')->execute([$modus, $extra, $k['id']]);
            meldung(t('profile.saved', ['name' => $k['name']]));
            umleiten('teacher.php#class-' . $k['id']);

        case 'code_neu':
            $k = eigene_klasse($wer['id'], $klasseId);
            $code = neuer_klassencode();
            db()->prepare('UPDATE klasse SET code = ? WHERE id = ?')->execute([$code, $k['id']]);
            meldung(t('teacher.new_code', ['name' => $k['name'], 'code' => $code]));
            umleiten('teacher.php#class-' . $k['id']);

        case 'klasse_weg':
            $k = eigene_klasse($wer['id'], $klasseId);
            db()->prepare('DELETE FROM klasse WHERE id = ?')->execute([$k['id']]);
            // SQLite may give a later class the same id again: it must not find this class's files.
            ordner_entfernen(material_ordner((int) $k['id']));
            ordner_entfernen(vorlagen_ordner((int) $k['id']));
            meldung(t('teacher.class_deleted', ['name' => $k['name']]));
            umleiten('teacher.php');

        default:
            http_response_code(400);
            exit(t('error.unknown_action'));
    }
}

$stmt = db()->prepare('SELECT * FROM klasse WHERE lehrer_id = ? ORDER BY aktiv DESC, angelegt DESC');
$stmt->execute([$wer['id']]);
$klassen = $stmt->fetchAll();
$teilnehmerJeKlasse = [];
foreach ($klassen as $k) {
    $stmt = db()->prepare('SELECT id, spitzname, zuletzt FROM teilnehmer WHERE klasse_id = ? ORDER BY spitzname COLLATE NOCASE');
    $stmt->execute([$k['id']]);
    $teilnehmerJeKlasse[$k['id']] = $stmt->fetchAll();
}

kopf(t('teacher.title'), $wer);
?>
<div class="zeile" style="justify-content: space-between">
  <h1><?= th('teacher.heading') ?></h1>
  <a class="knopf haupt" href="<?= KURS_APP_PFAD ?>open.php"><?= th('nav.open_layerling') ?></a>
</div>
<p class="gedaempft"><?= th('teacher.students_folder_hint') ?></p>
<?php if ($fehler !== null && $fehlerKlasse === null): ?>
<div class="hinweis fehler"><?= h($fehler) ?></div>
<?php endif; ?>

<form method="post" class="karte">
  <?= csrf_feld() ?>
  <input type="hidden" name="aktion" value="klasse_neu">
  <label for="name"><?= th('teacher.new_class') ?></label>
  <div class="zeile">
    <input type="text" id="name" name="name" maxlength="60" placeholder="<?= h(t('teacher.new_class_placeholder')) ?>" required>
    <button class="knopf haupt"><?= th('teacher.create') ?></button>
  </div>
  <label class="haken"><input type="checkbox" name="selbst"> <?= th('teacher.allow_self_join') ?></label>
</form>

<?php foreach ($klassen as $k): $tn = $teilnehmerJeKlasse[$k['id']]; $kid = (int) $k['id']; ?>
<details class="karte klasse <?= $k['aktiv'] ? '' : 'ruht' ?>" id="class-<?= $kid ?>"<?= $fehlerKlasse === $kid ? ' open' : '' ?>>
  <summary class="klasse-kopf">
    <span class="pfeil" aria-hidden="true"></span>
    <span class="klasse-titel">
      <h2><?= h($k['name']) ?><?= $k['aktiv'] ? '' : ' ' . h(t('teacher.paused_suffix')) ?></h2>
      <span class="gedaempft"><?= th('teacher.participants', ['n' => count($tn)]) ?> · <?= th($k['selbst_beitreten'] ? 'teacher.self_join_on' : 'teacher.self_join_off') ?></span>
    </span>
    <span class="code-anzeige" title="<?= h(t('login.class_code')) ?>"><?= h($k['code']) ?></span>
  </summary>
  <div class="klasse-inhalt">
  <?php if ($fehler !== null && $fehlerKlasse === $kid): ?>
  <div class="hinweis fehler"><?= h($fehler) ?></div>
  <?php endif; ?>

  <div class="zeile">
    <a class="knopf haupt" href="<?= KURS_APP_PFAD ?>class.php?id=<?= $kid ?>"><?= th('teacher.designs') ?></a>
    <?php if ($tn): ?><a class="knopf" href="<?= KURS_APP_PFAD ?>print.php?id=<?= $kid ?>"><?= th('teacher.print_slips') ?></a><?php endif; ?>
    <?php foreach ([
        'aktiv'    => $k['aktiv'] ? 'teacher.pause' : 'teacher.reopen',
        'selbst'   => $k['selbst_beitreten'] ? 'teacher.forbid_self_join' : 'teacher.allow_self_join_button',
        'code_neu' => 'teacher.new_code_button',
    ] as $aktion => $text): ?>
    <form method="post"><?= csrf_feld() ?><input type="hidden" name="aktion" value="<?= $aktion ?>"><input type="hidden" name="klasse" value="<?= $kid ?>"><button class="knopf"><?= th($text) ?></button></form>
    <?php endforeach; ?>
    <form method="post" onsubmit="<?= rueckfrage(t('teacher.delete_class_confirm', ['name' => $k['name']])) ?>"><?= csrf_feld() ?><input type="hidden" name="aktion" value="klasse_weg"><input type="hidden" name="klasse" value="<?= $kid ?>"><button class="knopf leise gefahr"><?= th('teacher.delete_class') ?></button></form>
  </div>

  <details class="umbenennen" style="margin-top: 12px">
    <summary class="knopf leise"><?= th('teacher.rename_class') ?></summary>
    <form method="post" class="zeile">
      <?= csrf_feld() ?><input type="hidden" name="aktion" value="klasse_umbenennen"><input type="hidden" name="klasse" value="<?= $kid ?>">
      <input type="text" name="name" value="<?= h($k['name']) ?>" maxlength="60" required aria-label="<?= h(t('teacher.rename_class')) ?>">
      <button class="knopf"><?= th('common.save') ?></button>
    </form>
    <p class="gedaempft"><?= th('teacher.rename_class_hint') ?></p>
  </details>

  <?php if (count(sprachen()) > 1): ?>
  <form method="post" class="zeile" style="margin-top: 12px">
    <?= csrf_feld() ?><input type="hidden" name="aktion" value="sprache"><input type="hidden" name="klasse" value="<?= $kid ?>">
    <label for="sprache-<?= $kid ?>" style="margin: 0"><?= th('teacher.class_language') ?></label>
    <select id="sprache-<?= $kid ?>" name="sprache" class="schmal" onchange="this.form.submit()">
      <?php foreach (sprachen() as $code => $name): ?>
      <option value="<?= h($code) ?>"<?= $code === $k['sprache'] ? ' selected' : '' ?>><?= h($name) ?></option>
      <?php endforeach; ?>
    </select>
    <noscript><button class="knopf"><?= th('common.save') ?></button></noscript>
    <span class="gedaempft"><?= th('teacher.class_language_hint') ?></span>
  </form>
  <?php endif; ?>

  <form method="post" class="zeile" style="margin-top: 12px">
    <?= csrf_feld() ?><input type="hidden" name="aktion" value="editor"><input type="hidden" name="klasse" value="<?= $kid ?>">
    <label for="editor-<?= $kid ?>" style="margin: 0"><?= th('profile.label') ?></label>
    <select id="editor-<?= $kid ?>" name="editor_modus" class="schmal" onchange="this.form.submit()">
      <?php foreach (['' => 'profile.mode_browser', 'simple' => 'profile.mode_simple', 'full' => 'profile.mode_full'] as $wert => $text): ?>
      <option value="<?= h($wert) ?>"<?= $wert === $k['editor_modus'] ? ' selected' : '' ?>><?= th($text) ?></option>
      <?php endforeach; ?>
    </select>
    <noscript><button class="knopf"><?= th('common.save') ?></button></noscript>
    <span class="gedaempft"><?= th('profile.hint') ?></span>
  </form>
  <details class="umbenennen profil"<?= $fehler !== null && $fehlerKlasse === $kid && isset($_POST['editor_extra']) ? ' open' : '' ?>>
    <summary class="knopf leise"><?= th('profile.tools') ?><?= $k['editor_extra'] !== '' ? ' ✓' : '' ?></summary>
    <form method="post">
      <?= csrf_feld() ?><input type="hidden" name="aktion" value="editor"><input type="hidden" name="klasse" value="<?= $kid ?>">
      <input type="hidden" name="editor_modus" value="<?= h($k['editor_modus']) ?>">
      <p class="gedaempft"><?= th('profile.tools_hint') ?> <a href="https://github.com/henmedia/layerling#editor-profiles" target="_blank" rel="noopener"><?= th('profile.tools_docs') ?></a></p>
      <textarea name="editor_extra" rows="7" class="profil-json" spellcheck="false" placeholder="<?= h('{"tools": {"lid": {"visible": false}, "print-check": {"visible": true}}}') ?>"><?= h(isset($_POST['editor_extra']) && $fehlerKlasse === $kid ? (string) $_POST['editor_extra'] : $k['editor_extra']) ?></textarea>
      <button class="knopf"><?= th('common.save') ?></button>
    </form>
  </details>

  <form method="post">
    <?= csrf_feld() ?>
    <input type="hidden" name="aktion" value="teilnehmer_neu">
    <input type="hidden" name="klasse" value="<?= $kid ?>">
    <label for="namen-<?= $kid ?>"><?= th('teacher.add_participants') ?></label>
    <div class="zeile">
      <input type="text" id="namen-<?= $kid ?>" name="namen" placeholder="<?= h(t('teacher.add_participants_placeholder')) ?>">
      <button class="knopf"><?= th('teacher.add') ?></button>
    </div>
  </form>

  <?php if ($tn): ?>
  <table class="teilnehmer">
    <thead><tr><th><?= th('login.nickname') ?></th><th><?= th('teacher.last_login') ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($tn as $t): $tid = (int) $t['id']; ?>
      <tr>
        <td><?= h($t['spitzname']) ?></td>
        <td class="gedaempft"><?= $t['zuletzt'] ? h(wann((int) strtotime($t['zuletzt'] . ' UTC'))) : th('teacher.never') ?></td>
        <td class="aktionen">
          <details class="umbenennen">
            <summary class="knopf leise"><?= th('teacher.rename') ?></summary>
            <form method="post" class="zeile">
              <?= csrf_feld() ?><input type="hidden" name="aktion" value="teilnehmer_umbenennen"><input type="hidden" name="klasse" value="<?= $kid ?>"><input type="hidden" name="teilnehmer" value="<?= $tid ?>">
              <input type="text" name="spitzname" value="<?= h($t['spitzname']) ?>" maxlength="24" required aria-label="<?= h(t('student.rename_label')) ?>">
              <button class="knopf"><?= th('common.save') ?></button>
            </form>
          </details>
          <form method="post" onsubmit="<?= rueckfrage(t('teacher.remove_confirm', ['name' => $t['spitzname']])) ?>"><?= csrf_feld() ?><input type="hidden" name="aktion" value="teilnehmer_weg"><input type="hidden" name="klasse" value="<?= $kid ?>"><input type="hidden" name="teilnehmer" value="<?= $tid ?>"><button class="knopf leise gefahr"><?= th('teacher.remove') ?></button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
  </div>
</details>
<?php endforeach; ?>
<script>
// After an action (address ends in #class-N), show that class opened.
(function () {
  var d = location.hash && document.getElementById(location.hash.slice(1));
  if (d && d.tagName === 'DETAILS') { d.open = true; d.scrollIntoView({ block: 'start' }); }
  // Keep the address in step when opening and closing, so that a reload keeps the state.
  document.querySelectorAll('details.klasse').forEach(function (k) {
    k.addEventListener('toggle', function () {
      if (k.open) { history.replaceState(null, '', '#' + k.id); }
      else if (location.hash === '#' + k.id) { history.replaceState(null, '', location.pathname); }
    });
  });
})();
</script>

<?php if (!$klassen): ?>
<p class="gedaempft" style="margin-top: 20px"><?= th('teacher.no_classes') ?></p>
<?php endif; ?>
<?php
fuss();
