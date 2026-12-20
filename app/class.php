<?php
// One class at a glance: class dates, starter designs and course material (right away or from a date on),
// every participant's designs.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/layout.php';
require_once dirname(__DIR__, 2) . '/lib/designs.php';
require_once dirname(__DIR__, 2) . '/lib/material.php';
require_once dirname(__DIR__, 2) . '/lib/termine.php';

$wer = lehrer_pflicht();

$stmt = db()->prepare('SELECT * FROM klasse WHERE id = ? AND lehrer_id = ?');
$stmt->execute([(int) ($_GET['id'] ?? $_POST['klasse'] ?? 0), $wer['id']]);
$klasse = $stmt->fetch();
if (!$klasse) {
    http_response_code(404);
    exit(t('error.no_class'));
}
$klasseId = (int) $klasse['id'];
faellige_vorlagen_verteilen($klasseId);
$selbst = 'class.php?id=' . $klasseId;
$fehler = null;
$fehlerBereich = null;
// Section to show open: the one an action came from (?open=…), or the one with an error.
$offen = (string) ($_GET['open'] ?? '');

$eigene = entwuerfe_in(benutzer_ordner($wer['kennung']));

/** Folder names (kennung) of all participants of the class. */
function kennungen(int $klasseId): array
{
    $stmt = db()->prepare('SELECT kennung FROM teilnehmer WHERE klasse_id = ?');
    $stmt->execute([$klasseId]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

/** File name as in store.php (sharedProjectStem): no path or control characters. */
function sicherer_dateiname(string $name): string
{
    $stamm = preg_replace('/\.(lyl|skf)$/i', '', basename(str_replace('\\', '/', $name))) ?? '';
    $stamm = preg_replace('/[<>:"\/\\\\|?*\x00-\x1f]/', '_', $stamm) ?? '';
    $stamm = trim(preg_replace('/\s+/', ' ', $stamm) ?? '');
    $stamm = ltrim($stamm, '.');
    return ($stamm === '' ? 'starter' : substr($stamm, 0, 115)) . '.lyl';
}

/** Gives a starter design of the class to every participant. Returns the message text. */
function an_alle(int $klasseId, string $name): string
{
    $ziel = vorlagen_ordner($klasseId) . DIRECTORY_SEPARATOR . $name;
    $neu = 0;
    $hatten = 0;
    foreach (kennungen($klasseId) as $kennung) {
        if (entwurf_kopieren($ziel, benutzer_ordner($kennung))) {
            $neu++;
        } else {
            $hatten++;
        }
    }
    $text = t('class.distributed', ['name' => preg_replace('/\.lyl$/i', '', $name), 'n' => $neu]);
    if ($hatten > 0) {
        $text .= ' ' . t('class.distributed_kept', ['n' => $hatten]);
    }
    return $text . ' ' . t('class.distributed_later');
}

/**
 * Stores a file as a starter design and gives it to every participant, or with a date id keeps it until that date.
 * Returns the message text.
 */
function verteilen(int $klasseId, string $quelle, string $name, ?int $terminId): string
{
    $ordner = vorlagen_ordner($klasseId);
    if (!is_dir($ordner)) {
        mkdir($ordner, 0770, true);
    }
    $ziel = $ordner . DIRECTORY_SEPARATOR . $name;
    if (file_exists($ziel)) {
        unlink($ziel);
        foreach (glob($ordner . DIRECTORY_SEPARATOR . KURS_VORSCHAU_ORDNER . DIRECTORY_SEPARATOR . glob_escape($name) . '.*') ?: [] as $alt) {
            unlink($alt);
        }
    }
    entwurf_kopieren($quelle, $ordner);
    freigabe_setzen($klasseId, FREIGABE_VORLAGE, $name, $terminId);
    if ($terminId !== null) {
        return t('class.distribute_scheduled', ['name' => preg_replace('/\.lyl$/i', '', $name),
            'date' => termin_text((array) termin($klasseId, $terminId), false)]);
    }
    return an_alle($klasseId, $name);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_pruefen();
    $aktion = (string) ($_POST['aktion'] ?? '');
    $fehlerBereich = str_starts_with($aktion, 'material_') ? 'material' : (str_starts_with($aktion, 'termin_') ? 'dates' : 'starters');
    // Release choice of the forms that hand something out: right away or from a class date on.
    [$terminId, $wahlFehler] = freigabe_wahl($klasseId, (string) ($_POST['freigabe'] ?? ''));
    if ($wahlFehler !== null) {
        $fehler = $wahlFehler;
        $aktion = '';
    }

    if ($aktion === '') {
        // Error from the release choice, shown below.
    } elseif ($aktion === 'termin_neu' || $aktion === 'termin_aendern') {
        $eingabe = termin_eingabe(trim((string) ($_POST['datum'] ?? '')), trim((string) ($_POST['beginn'] ?? '')), trim((string) ($_POST['ende'] ?? '')));
        $id = (int) ($_POST['termin'] ?? 0);
        if (is_string($eingabe)) {
            $fehler = $eingabe;
        } elseif ($aktion === 'termin_aendern' && termin($klasseId, $id) === null) {
            $fehler = t('dates.unknown');
        } else {
            if ($aktion === 'termin_neu') {
                db()->prepare('INSERT INTO termin (klasse_id, datum, beginn, ende) VALUES (?, ?, ?, ?)')
                    ->execute([$klasseId, ...$eingabe]);
                meldung(t('dates.added', ['date' => termin_text(['datum' => $eingabe[0], 'beginn' => $eingabe[1], 'ende' => $eingabe[2]])]));
            } else {
                db()->prepare('UPDATE termin SET datum = ?, beginn = ?, ende = ? WHERE id = ? AND klasse_id = ?')
                    ->execute([...$eingabe, $id, $klasseId]);
                meldung(t('dates.changed', ['date' => termin_text(['datum' => $eingabe[0], 'beginn' => $eingabe[1], 'ende' => $eingabe[2]])]));
            }
            umleiten($selbst . '&open=dates');
        }
    } elseif ($aktion === 'termin_weg') {
        $problem = termin_loeschen($klasseId, (int) ($_POST['termin'] ?? 0));
        if ($problem !== null) {
            $fehler = $problem;
        } else {
            meldung(t('dates.removed'));
            umleiten($selbst . '&open=dates');
        }
    } elseif ($aktion === 'aus_ordner') {
        $gewaehlt = (string) ($_POST['entwurf'] ?? '');
        $treffer = null;
        foreach ($eigene as $e) {
            if (ltrim($e['unterordner'] . '/' . $e['datei'], '/') === $gewaehlt) {
                $treffer = $e;
            }
        }
        if ($treffer === null) {
            $fehler = t('class.not_in_folder');
        } else {
            $quelle = benutzer_ordner($wer['kennung']) . ($treffer['unterordner'] !== '' ? DIRECTORY_SEPARATOR . $treffer['unterordner'] : '')
                . DIRECTORY_SEPARATOR . $treffer['datei'];
            meldung(verteilen($klasseId, $quelle, sicherer_dateiname($treffer['datei']), $terminId));
            umleiten($selbst . '&open=starters');
        }
    } elseif ($aktion === 'hochladen') {
        $datei = $_FILES['datei'] ?? null;
        if (!is_array($datei) || ($datei['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $fehler = t('class.upload_failed', ['max' => ini_get('upload_max_filesize')]);
        } elseif (!preg_match('/\.lyl$/i', (string) $datei['name']) || !sieht_aus_wie_lyl((string) $datei['tmp_name'])) {
            $fehler = t('class.not_lyl');
        } else {
            $name = sicherer_dateiname((string) $datei['name']);
            $zwischen = vorlagen_ordner($klasseId) . DIRECTORY_SEPARATOR . '.upload';
            if (!is_dir($zwischen)) {
                mkdir($zwischen, 0770, true);
            }
            $tmp = $zwischen . DIRECTORY_SEPARATOR . $name;
            move_uploaded_file((string) $datei['tmp_name'], $tmp);
            $text = verteilen($klasseId, $tmp, $name, $terminId);
            unlink($tmp);
            meldung($text);
            umleiten($selbst . '&open=starters');
        }
    } elseif ($aktion === 'vorlage_weg') {
        $name = sicherer_dateiname((string) ($_POST['datei'] ?? ''));
        $pfad = vorlagen_ordner($klasseId) . DIRECTORY_SEPARATOR . $name;
        if (is_file($pfad)) {
            unlink($pfad);
            foreach (glob(vorlagen_ordner($klasseId) . DIRECTORY_SEPARATOR . KURS_VORSCHAU_ORDNER . DIRECTORY_SEPARATOR . glob_escape($name) . '.*') ?: [] as $alt) {
                unlink($alt);
            }
            meldung(t('class.starter_removed'));
        }
        freigabe_setzen($klasseId, FREIGABE_VORLAGE, $name, null);
        umleiten($selbst . '&open=starters');
    } elseif ($aktion === 'vorlage_freigabe') {
        // Only for starters still waiting: another date, or hand out now.
        $name = sicherer_dateiname((string) ($_POST['datei'] ?? ''));
        if (is_file(vorlagen_ordner($klasseId) . DIRECTORY_SEPARATOR . $name) && isset(freigaben($klasseId, FREIGABE_VORLAGE)[$name])) {
            freigabe_setzen($klasseId, FREIGABE_VORLAGE, $name, $terminId);
            meldung($terminId === null ? an_alle($klasseId, $name)
                : t('class.distribute_scheduled', ['name' => preg_replace('/\.lyl$/i', '', $name), 'date' => termin_text((array) termin($klasseId, $terminId), false)]));
        }
        umleiten($selbst . '&open=starters');
    } elseif ($aktion === 'material_hoch') {
        // Several files at once; a file of the same name is replaced.
        $d = $_FILES['dateien'] ?? null;
        $namen = is_array($d) && is_array($d['name'] ?? null) ? $d['name'] : [];
        $gut = [];
        $schlecht = [];
        foreach ($namen as $i => $roh) {
            $fehlerCode = (int) ($d['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($fehlerCode === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $name = material_dateiname((string) $roh);
            if ($fehlerCode !== UPLOAD_ERR_OK) {
                $schlecht[] = t('material.too_large', ['name' => (string) $roh, 'max' => ini_get('upload_max_filesize')]);
            } elseif ($name === null) {
                $schlecht[] = t('material.not_allowed', ['name' => (string) $roh]);
            } else {
                $ordner = material_ordner($klasseId);
                if (!is_dir($ordner)) {
                    mkdir($ordner, 0770, true);
                }
                if (move_uploaded_file((string) $d['tmp_name'][$i], $ordner . DIRECTORY_SEPARATOR . $name)) {
                    $gut[] = $name;
                    freigabe_setzen($klasseId, FREIGABE_MATERIAL, $name, $terminId);
                } else {
                    $schlecht[] = t('material.too_large', ['name' => (string) $roh, 'max' => ini_get('upload_max_filesize')]);
                }
            }
        }
        if ($gut === [] && $schlecht === []) {
            // Nothing arrived at all: usually the whole request was larger than post_max_size.
            $fehler = t('material.nothing', ['max' => ini_get('post_max_size')]);
        } elseif ($schlecht !== []) {
            $fehler = implode(' ', $schlecht) . ($gut !== [] ? ' ' . t('material.uploaded', ['n' => count($gut)]) : '');
        } else {
            meldung(t('material.uploaded', ['n' => count($gut)]) . ($terminId !== null
                ? ' ' . t('material.visible_from', ['date' => termin_text((array) termin($klasseId, $terminId), false)]) : ''));
            umleiten($selbst . '&open=material');
        }
    } elseif ($aktion === 'material_weg') {
        $pfad = material_pfad($klasseId, (string) ($_POST['datei'] ?? ''));
        if ($pfad !== null) {
            unlink($pfad);
            freigabe_setzen($klasseId, FREIGABE_MATERIAL, basename($pfad), null);
            meldung(t('material.removed', ['name' => basename($pfad)]));
        }
        umleiten($selbst . '&open=material');
    } elseif ($aktion === 'material_freigabe') {
        $pfad = material_pfad($klasseId, (string) ($_POST['datei'] ?? ''));
        if ($pfad !== null) {
            freigabe_setzen($klasseId, FREIGABE_MATERIAL, basename($pfad), $terminId);
            meldung($terminId === null ? t('material.visible_now', ['name' => basename($pfad)])
                : t('material.visible_from_file', ['name' => basename($pfad), 'date' => termin_text((array) termin($klasseId, $terminId), false)]));
        }
        umleiten($selbst . '&open=material');
    } elseif ($aktion === 'nachreichen') {
        $n = 0;
        foreach (kennungen($klasseId) as $kennung) {
            $n += vorlagen_geben($klasseId, $kennung);
        }
        meldung($n > 0 ? t('class.resent', ['n' => $n]) : t('class.resent_none'));
        umleiten($selbst . '&open=starters');
    } else {
        http_response_code(400);
        exit(t('error.unknown_action'));
    }
}

$stmt = db()->prepare('SELECT id, spitzname, kennung, zuletzt FROM teilnehmer WHERE klasse_id = ? ORDER BY spitzname COLLATE NOCASE');
$stmt->execute([$klasseId]);
$teilnehmer = $stmt->fetchAll();
$vorlagen = vorlagen($klasseId);
$material = material_liste($klasseId);
$termine = termine($klasseId);
$vorlagenFreigabe = freigaben($klasseId, FREIGABE_VORLAGE);
$materialFreigabe = freigaben($klasseId, FREIGABE_MATERIAL);

/** A release choice that sends its form as soon as it changes. */
function freigabe_auswahl(int $klasseId, ?int $gewaehlt, string $id = ''): string
{
    return '<select name="freigabe"' . ($id !== '' ? ' id="' . h($id) . '"' : '') . ' class="schmal" aria-label="' . h(t('release.label')) . '"'
        . ($id === '' ? ' onchange="this.form.submit()"' : '') . '>' . freigabe_optionen($klasseId, $gewaehlt) . '</select>'
        . ($id === '' ? '<noscript><button class="knopf">OK</button></noscript>' : '');
}

/**
 * Preview of a starter design. The starters folder is not reachable through store.php, so the (small) PNG is
 * put into the page as a data URL; null when there is no preview yet.
 */
function vorlage_bild(int $klasseId, array $v): ?string
{
    $datei = vorschau_datei(vorlagen_ordner($klasseId), $v['datei']);
    if ($datei === null || filesize($datei) > 1024 * 1024) {
        return null;
    }
    return 'data:image/png;base64,' . base64_encode((string) file_get_contents($datei));
}

kopf($klasse['name'], $wer);
?>
<p><a href="<?= KURS_APP_PFAD ?>teacher.php#class-<?= $klasseId ?>">← <?= th('teacher.heading') ?></a></p>
<div class="klasse-kopf">
  <h1><?= h($klasse['name']) ?><?= $klasse['aktiv'] ? '' : ' ' . h(t('teacher.paused_suffix')) ?></h1>
  <span class="code-anzeige" title="<?= h(t('login.class_code')) ?>"><?= h($klasse['code']) ?></span>
</div>
<?php if ($fehler !== null): ?>
<div class="hinweis fehler"><?= h($fehler) ?></div>
<?php endif; ?>

<details class="karte klappe" id="dates"<?= $offen === 'dates' || ($fehler !== null && $fehlerBereich === 'dates') ? ' open' : '' ?>>
  <summary>
    <span class="pfeil" aria-hidden="true"></span>
    <h2><?= th('dates.heading') ?></h2>
    <span class="anzahl"><?= count($termine) ?></span>
  </summary>
  <div class="klappe-inhalt">
  <p class="gedaempft" style="margin-top: 0"><?= th('dates.intro') ?></p>
  <?php if ($termine): ?>
  <table class="termine">
    <?php foreach ($termine as $t): $vorbei = $t['zeit'] <= jetzt_lokal(); ?>
    <tr<?= $vorbei ? ' class="vorbei"' : '' ?>>
      <td><?= h(termin_text($t)) ?><?= $vorbei ? ' <span class="gedaempft">· ' . th('dates.past') . '</span>' : '' ?></td>
      <td style="text-align: right">
        <details class="umbenennen">
          <summary class="knopf leise"><?= th('dates.change') ?></summary>
          <form method="post" class="zeile termin-form">
            <?= csrf_feld() ?><input type="hidden" name="aktion" value="termin_aendern"><input type="hidden" name="klasse" value="<?= $klasseId ?>">
            <input type="hidden" name="termin" value="<?= (int) $t['id'] ?>">
            <input type="date" name="datum" value="<?= h($t['datum']) ?>" required aria-label="<?= h(t('dates.date')) ?>">
            <input type="time" name="beginn" value="<?= h($t['beginn']) ?>" required aria-label="<?= h(t('dates.start')) ?>">
            <span aria-hidden="true">–</span>
            <input type="time" name="ende" value="<?= h((string) $t['ende']) ?>" aria-label="<?= h(t('dates.end')) ?>">
            <button class="knopf"><?= th('common.save') ?></button>
          </form>
        </details>
        <form method="post" onsubmit="return confirm(<?= h((string) json_encode(t('dates.remove_confirm', ['date' => termin_text($t)]), JSON_UNESCAPED_UNICODE)) ?>)">
          <?= csrf_feld() ?><input type="hidden" name="aktion" value="termin_weg"><input type="hidden" name="klasse" value="<?= $klasseId ?>">
          <input type="hidden" name="termin" value="<?= (int) $t['id'] ?>"><button class="knopf leise gefahr"><?= th('teacher.remove') ?></button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
  <?php else: ?>
  <p class="gedaempft"><?= th('dates.none_yet') ?></p>
  <?php endif; ?>
  <form method="post" class="zeile termin-form" style="margin-top: 16px">
    <?= csrf_feld() ?><input type="hidden" name="aktion" value="termin_neu"><input type="hidden" name="klasse" value="<?= $klasseId ?>">
    <label for="termin-datum" style="margin: 0"><?= th('dates.new') ?></label>
    <input type="date" id="termin-datum" name="datum" required aria-label="<?= h(t('dates.date')) ?>">
    <input type="time" name="beginn" required aria-label="<?= h(t('dates.start')) ?>">
    <span aria-hidden="true">–</span>
    <input type="time" name="ende" aria-label="<?= h(t('dates.end')) ?>">
    <button class="knopf haupt"><?= th('dates.add') ?></button>
  </form>
  </div>
</details>

<details class="karte klappe" id="starters"<?= $offen === 'starters' || ($fehler !== null && $fehlerBereich === 'starters') ? ' open' : '' ?>>
  <summary>
    <span class="pfeil" aria-hidden="true"></span>
    <h2><?= th('class.starters') ?></h2>
    <span class="anzahl"><?= count($vorlagen) ?></span>
  </summary>
  <div class="klappe-inhalt">
  <p class="gedaempft" style="margin-top: 0"><?= th('class.starters_intro') ?></p>
  <?php if ($vorlagen): ?>
  <div class="kacheln">
    <?php foreach ($vorlagen as $v): ?>
    <div>
      <?php $wartet = $vorlagenFreigabe[$v['datei']] ?? null; ?>
      <?= kachel($v, vorlage_bild($klasseId, $v), null, $wartet !== null
          ? th('release.waiting', ['date' => termin_text($wartet, false)]) : h(wann($v['geaendert']))) ?>
      <?php if ($wartet !== null): ?>
      <form method="post">
        <?= csrf_feld() ?><input type="hidden" name="aktion" value="vorlage_freigabe"><input type="hidden" name="klasse" value="<?= $klasseId ?>">
        <input type="hidden" name="datei" value="<?= h($v['datei']) ?>"><?= freigabe_auswahl($klasseId, (int) $wartet['id']) ?>
      </form>
      <?php endif; ?>
      <form method="post" onsubmit="return confirm(<?= h((string) json_encode(t('class.starter_remove_confirm'), JSON_UNESCAPED_UNICODE)) ?>)">
        <?= csrf_feld() ?><input type="hidden" name="aktion" value="vorlage_weg"><input type="hidden" name="klasse" value="<?= $klasseId ?>">
        <input type="hidden" name="datei" value="<?= h($v['datei']) ?>"><button class="knopf leise gefahr"><?= th('teacher.remove') ?></button>
      </form>
    </div>
    <?php endforeach; ?>
  </div>
  <form method="post" class="zeile" style="margin-top: 8px">
    <?= csrf_feld() ?><input type="hidden" name="aktion" value="nachreichen"><input type="hidden" name="klasse" value="<?= $klasseId ?>">
    <button class="knopf"><?= th('class.resend') ?></button>
    <span class="gedaempft"><?= th('class.resend_hint') ?></span>
  </form>
  <?php endif; ?>

  <form method="post" class="zeile" style="margin-top: 16px">
    <?= csrf_feld() ?><input type="hidden" name="aktion" value="aus_ordner"><input type="hidden" name="klasse" value="<?= $klasseId ?>">
    <label for="entwurf" style="margin: 0"><?= th('class.from_folder') ?></label>
    <select id="entwurf" name="entwurf" required <?= $eigene ? '' : 'disabled' ?>>
      <?php if (!$eigene): ?><option><?= th('class.folder_empty') ?></option><?php endif; ?>
      <?php foreach ($eigene as $e): $wert = ltrim($e['unterordner'] . '/' . $e['datei'], '/'); ?>
      <option value="<?= h($wert) ?>"><?= h(($e['unterordner'] !== '' ? $e['unterordner'] . ' / ' : '') . $e['name']) ?> (<?= h(wann($e['geaendert'])) ?>)</option>
      <?php endforeach; ?>
    </select>
    <?= $termine ? freigabe_auswahl($klasseId, null, 'freigabe-ordner') : '' ?>
    <button class="knopf haupt" <?= $eigene ? '' : 'disabled' ?>><?= th('class.distribute') ?></button>
  </form>
  <form method="post" enctype="multipart/form-data" class="zeile" style="margin-top: 10px">
    <?= csrf_feld() ?><input type="hidden" name="aktion" value="hochladen"><input type="hidden" name="klasse" value="<?= $klasseId ?>">
    <label for="datei" style="margin: 0"><?= th('class.or_upload') ?></label>
    <input type="file" id="datei" name="datei" accept=".lyl" required>
    <?= $termine ? freigabe_auswahl($klasseId, null, 'freigabe-datei') : '' ?>
    <button class="knopf"><?= th('class.upload') ?></button>
  </form>
  </div>
</details>

<details class="karte klappe" id="material"<?= $offen === 'material' || ($fehler !== null && $fehlerBereich === 'material') ? ' open' : '' ?>>
  <summary>
    <span class="pfeil" aria-hidden="true"></span>
    <h2><?= th('material.heading') ?></h2>
    <span class="anzahl"><?= count($material) ?></span>
  </summary>
  <div class="klappe-inhalt">
  <p class="gedaempft" style="margin-top: 0"><?= th('material.intro') ?></p>
  <?php if ($material): ?>
  <table class="material">
    <?php foreach ($material as $m): ?>
    <tr>
      <td><a href="<?= h(material_adresse($klasseId, $m['datei'])) ?>"><?= h($m['datei']) ?></a></td>
      <td class="gedaempft"><?= h(groesse_text($m['groesse'])) ?></td>
      <td class="gedaempft"><?= h(wann($m['geaendert'])) ?></td>
      <td>
        <?php $ab = $materialFreigabe[$m['datei']] ?? null; ?>
        <?php if ($termine || $ab !== null): ?>
        <form method="post">
          <?= csrf_feld() ?><input type="hidden" name="aktion" value="material_freigabe"><input type="hidden" name="klasse" value="<?= $klasseId ?>">
          <input type="hidden" name="datei" value="<?= h($m['datei']) ?>"><?= freigabe_auswahl($klasseId, $ab !== null ? (int) $ab['id'] : null) ?>
        </form>
        <?php if ($ab !== null && !freigegeben($materialFreigabe, $m['datei'])): ?><span class="gedaempft"><?= th('release.hidden_yet') ?></span><?php endif; ?>
        <?php endif; ?>
      </td>
      <td style="text-align: right">
        <form method="post" onsubmit="return confirm(<?= h((string) json_encode(t('material.remove_confirm', ['name' => $m['datei']]), JSON_UNESCAPED_UNICODE)) ?>)">
          <?= csrf_feld() ?><input type="hidden" name="aktion" value="material_weg"><input type="hidden" name="klasse" value="<?= $klasseId ?>">
          <input type="hidden" name="datei" value="<?= h($m['datei']) ?>"><button class="knopf leise gefahr"><?= th('teacher.remove') ?></button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
  <?php else: ?>
  <p class="gedaempft"><?= th('material.none_yet') ?></p>
  <?php endif; ?>
  <form method="post" enctype="multipart/form-data" class="zeile" style="margin-top: 16px">
    <?= csrf_feld() ?><input type="hidden" name="aktion" value="material_hoch"><input type="hidden" name="klasse" value="<?= $klasseId ?>">
    <input type="file" id="dateien" name="dateien[]" multiple required aria-label="<?= h(t('material.choose')) ?>">
    <?= $termine ? freigabe_auswahl($klasseId, null, 'freigabe-material') : '' ?>
    <button class="knopf haupt"><?= th('material.upload') ?></button>
    <span class="gedaempft"><?= th('material.limit', ['max' => ini_get('upload_max_filesize')]) ?></span>
  </form>
  </div>
</details>

<h2><?= th('class.participant_designs') ?></h2>
<p class="gedaempft"><?= th('class.participant_designs_intro') ?></p>
<?php if (!$teilnehmer): ?>
<p class="gedaempft"><?= th('class.nobody') ?></p>
<?php endif; ?>
<?php foreach ($teilnehmer as $t): $liste = entwuerfe_in(benutzer_ordner($t['kennung'])); ?>
<details class="karte klappe" id="tn-<?= (int) $t['id'] ?>">
  <summary>
    <span class="pfeil" aria-hidden="true"></span>
    <h2><?= h($t['spitzname']) ?></h2>
    <span class="anzahl" title="<?= h(t('class.design_count', ['n' => count($liste)])) ?>"><?= count($liste) ?></span>
    <span class="gedaempft klappe-info"><?= th('teacher.last_login') ?>: <?= $t['zuletzt'] ? h(wann((int) strtotime($t['zuletzt'] . ' UTC'))) : th('teacher.never') ?></span>
  </summary>
  <div class="klappe-inhalt">
  <?php if ($liste): ?>
  <div class="kacheln" style="margin-top: 0">
    <?php foreach ($liste as $e):
        // Click opens the design in layerling (read-only copy for the teacher); the file stays downloadable.
        $oeffnen = editor_adresse($t['kennung'], $e);
        if ($oeffnen !== null) {
            $oeffnen .= '&' . http_build_query(['back' => 'class.php?id=' . $klasseId]);
        }
        $laden = store_adresse($t['kennung'], $e, false); ?>
    <div>
      <?= kachel($e, $e['vorschau'] ? store_adresse($t['kennung'], $e, true) : null, $oeffnen ?? $laden,
          h(wann($e['geaendert'])) . ($e['unterordner'] !== '' ? ' · ' . h($e['unterordner']) : ''),
          t($oeffnen !== null ? 'class.open' : 'class.download', ['name' => $e['name']])) ?>
      <?php if ($oeffnen !== null): ?>
      <a class="knopf leise" href="<?= h($laden) ?>" title="<?= h(t('class.download', ['name' => $e['name']])) ?>"><?= th('class.download_short') ?></a>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
  <p class="gedaempft" style="margin: 0"><?= th('class.no_designs') ?></p>
  <?php endif; ?>
  </div>
</details>
<?php endforeach; ?>
<script>
// Starter designs, material and each participant's designs fold open and closed; each class remembers
// that in this browser.
// After an action the server opens its section (?open=…); the page stays at the top, where the message is.
(function () {
  var merker = 'classling.offen.<?= $klasseId ?>.';
  document.querySelectorAll('details.klappe').forEach(function (d) {
    try { if (localStorage.getItem(merker + d.id) === '1') { d.open = true; } } catch (e) {}
    d.addEventListener('toggle', function () {
      try { localStorage.setItem(merker + d.id, d.open ? '1' : '0'); } catch (e) {}
      // Closed by hand: drop ?open=… so that a reload does not open it again.
      var adresse = new URL(location.href);
      if (!d.open && adresse.searchParams.get('open') === d.id) {
        adresse.searchParams.delete('open');
        history.replaceState(null, '', adresse.pathname + adresse.search);
      }
    });
  });
})();
</script>
<?php
fuss();
