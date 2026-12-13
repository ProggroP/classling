<?php
// Eine Klasse im Überblick: Startentwürfe verteilen, Entwürfe aller Teilnehmenden ansehen.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/layout.php';
require_once dirname(__DIR__, 2) . '/lib/entwuerfe.php';

$wer = lehrer_pflicht();

$stmt = db()->prepare('SELECT * FROM klasse WHERE id = ? AND lehrer_id = ?');
$stmt->execute([(int) ($_GET['id'] ?? $_POST['klasse'] ?? 0), $wer['id']]);
$klasse = $stmt->fetch();
if (!$klasse) {
    http_response_code(404);
    exit('Diese Klasse gibt es nicht.');
}
$klasseId = (int) $klasse['id'];
$selbst = 'klasse.php?id=' . $klasseId;
$fehler = null;

$eigene = entwuerfe_in(benutzer_ordner($wer['kennung']));

/** Kennungen aller Teilnehmenden der Klasse. */
function kennungen(int $klasseId): array
{
    $stmt = db()->prepare('SELECT kennung FROM teilnehmer WHERE klasse_id = ?');
    $stmt->execute([$klasseId]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

/** Dateiname wie in store.php (sharedProjectStem): keine Pfad- und Steuerzeichen. */
function sicherer_dateiname(string $name): string
{
    $stamm = preg_replace('/\.(lyl|skf)$/i', '', basename(str_replace('\\', '/', $name))) ?? '';
    $stamm = preg_replace('/[<>:"\/\\\\|?*\x00-\x1f]/', '_', $stamm) ?? '';
    $stamm = trim(preg_replace('/\s+/', ' ', $stamm) ?? '');
    $stamm = ltrim($stamm, '.');
    return ($stamm === '' ? 'Startentwurf' : substr($stamm, 0, 115)) . '.lyl';
}

/** Legt eine Datei als Startentwurf ab und gibt sie allen Teilnehmenden. Meldungstext. */
function verteilen(int $klasseId, string $quelle, string $name): string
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
    $neu = 0;
    $hatten = 0;
    foreach (kennungen($klasseId) as $kennung) {
        if (entwurf_kopieren($ziel, benutzer_ordner($kennung))) {
            $neu++;
        } else {
            $hatten++;
        }
    }
    $text = '„' . preg_replace('/\.lyl$/i', '', $name) . "“ an {$neu} Teilnehmende verteilt.";
    if ($hatten > 0) {
        $text .= " {$hatten} hatten schon einen Entwurf mit diesem Namen, der bleibt unverändert.";
    }
    return $text . ' Wer später dazukommt, bekommt ihn auch.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_pruefen();
    $aktion = (string) ($_POST['aktion'] ?? '');

    if ($aktion === 'aus_ordner') {
        $gewaehlt = (string) ($_POST['entwurf'] ?? '');
        $treffer = null;
        foreach ($eigene as $e) {
            if (ltrim($e['unterordner'] . '/' . $e['datei'], '/') === $gewaehlt) {
                $treffer = $e;
            }
        }
        if ($treffer === null) {
            $fehler = 'Diesen Entwurf gibt es in deinem Ordner nicht.';
        } else {
            $quelle = benutzer_ordner($wer['kennung']) . ($treffer['unterordner'] !== '' ? DIRECTORY_SEPARATOR . $treffer['unterordner'] : '')
                . DIRECTORY_SEPARATOR . $treffer['datei'];
            meldung(verteilen($klasseId, $quelle, sicherer_dateiname($treffer['datei'])));
            umleiten($selbst);
        }
    } elseif ($aktion === 'hochladen') {
        $datei = $_FILES['datei'] ?? null;
        if (!is_array($datei) || ($datei['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $fehler = 'Die Datei kam nicht an. Ist sie größer als ' . ini_get('upload_max_filesize') . '?';
        } elseif (!preg_match('/\.lyl$/i', (string) $datei['name']) || !sieht_aus_wie_lyl((string) $datei['tmp_name'])) {
            $fehler = 'Das ist kein layerling-Entwurf (.lyl).';
        } else {
            $name = sicherer_dateiname((string) $datei['name']);
            $zwischen = vorlagen_ordner($klasseId) . DIRECTORY_SEPARATOR . '.upload';
            if (!is_dir($zwischen)) {
                mkdir($zwischen, 0770, true);
            }
            $tmp = $zwischen . DIRECTORY_SEPARATOR . $name;
            move_uploaded_file((string) $datei['tmp_name'], $tmp);
            $text = verteilen($klasseId, $tmp, $name);
            unlink($tmp);
            meldung($text);
            umleiten($selbst);
        }
    } elseif ($aktion === 'vorlage_weg') {
        $name = sicherer_dateiname((string) ($_POST['datei'] ?? ''));
        $pfad = vorlagen_ordner($klasseId) . DIRECTORY_SEPARATOR . $name;
        if (is_file($pfad)) {
            unlink($pfad);
            foreach (glob(vorlagen_ordner($klasseId) . DIRECTORY_SEPARATOR . KURS_VORSCHAU_ORDNER . DIRECTORY_SEPARATOR . glob_escape($name) . '.*') ?: [] as $alt) {
                unlink($alt);
            }
            meldung('Startentwurf entfernt. Wer ihn schon hat, behält seine Kopie.');
        }
        umleiten($selbst);
    } elseif ($aktion === 'nachreichen') {
        $n = 0;
        foreach (kennungen($klasseId) as $kennung) {
            $n += vorlagen_geben($klasseId, $kennung);
        }
        meldung($n > 0 ? "{$n} fehlende Startentwürfe nachgereicht." : 'Alle haben schon alle Startentwürfe.');
        umleiten($selbst);
    } else {
        http_response_code(400);
        exit('Unbekannte Aktion.');
    }
}

$stmt = db()->prepare('SELECT id, spitzname, kennung, zuletzt FROM teilnehmer WHERE klasse_id = ? ORDER BY spitzname COLLATE NOCASE');
$stmt->execute([$klasseId]);
$teilnehmer = $stmt->fetchAll();
$vorlagen = vorlagen($klasseId);

/** Eine Kachel wie auf der layerling-Startseite. */
function kachel(array $e, ?string $bild, ?string $link, string $unten): string
{
    $titel = h($e['name']);
    $bildHtml = $bild !== null
        ? '<img src="' . h($bild) . '" alt="" loading="lazy">'
        : '<span class="kachel-leer">Noch kein Vorschaubild</span>';
    $innen = '<span class="kachel-bild">' . $bildHtml . '</span><span class="kachel-name">' . $titel . '</span>'
        . '<span class="kachel-info">' . $unten . '</span>';
    return $link !== null
        ? '<a class="kachel" href="' . h($link) . '" title="' . $titel . ' herunterladen">' . $innen . '</a>'
        : '<div class="kachel">' . $innen . '</div>';
}

function wann(int $zeit): string
{
    $heute = date('Y-m-d');
    return date('Y-m-d', $zeit) === $heute ? 'heute ' . date('H:i', $zeit) : date('d.m.Y H:i', $zeit);
}

kopf($klasse['name'], $wer);
?>
<p><a href="<?= KURS_APP_PFAD ?>lehrer.php#klasse-<?= $klasseId ?>">← Meine Klassen</a></p>
<div class="klasse-kopf">
  <h1><?= h($klasse['name']) ?><?= $klasse['aktiv'] ? '' : ' (ruht)' ?></h1>
  <span class="code-anzeige" title="Klassencode"><?= h($klasse['code']) ?></span>
</div>
<?php if ($fehler !== null): ?>
<div class="hinweis fehler"><?= h($fehler) ?></div>
<?php endif; ?>

<h2>Startentwürfe</h2>
<section class="karte">
  <p class="gedaempft">Ein Startentwurf landet bei allen Teilnehmenden im eigenen Ordner, auch bei denen, die später dazukommen.
    Wer schon einen Entwurf mit gleichem Namen hat, behält seinen.</p>
  <?php if ($vorlagen): ?>
  <div class="kacheln">
    <?php foreach ($vorlagen as $v): ?>
    <div>
      <?= kachel($v, null, null, h(wann($v['geaendert']))) ?>
      <form method="post" onsubmit="return confirm('Startentwurf entfernen? Wer ihn schon hat, behält seine Kopie.')">
        <?= csrf_feld() ?><input type="hidden" name="aktion" value="vorlage_weg"><input type="hidden" name="klasse" value="<?= $klasseId ?>">
        <input type="hidden" name="datei" value="<?= h($v['datei']) ?>"><button class="knopf leise gefahr">Entfernen</button>
      </form>
    </div>
    <?php endforeach; ?>
  </div>
  <form method="post" class="zeile" style="margin-top: 8px">
    <?= csrf_feld() ?><input type="hidden" name="aktion" value="nachreichen"><input type="hidden" name="klasse" value="<?= $klasseId ?>">
    <button class="knopf">Fehlende nachreichen</button>
    <span class="gedaempft">falls jemand einen Startentwurf gelöscht hat und ihn neu braucht</span>
  </form>
  <?php endif; ?>

  <form method="post" class="zeile" style="margin-top: 16px">
    <?= csrf_feld() ?><input type="hidden" name="aktion" value="aus_ordner"><input type="hidden" name="klasse" value="<?= $klasseId ?>">
    <label for="entwurf" style="margin: 0">Aus meinem Ordner:</label>
    <select id="entwurf" name="entwurf" required <?= $eigene ? '' : 'disabled' ?>>
      <?php if (!$eigene): ?><option>In deinem Server-Ordner liegt noch kein Entwurf</option><?php endif; ?>
      <?php foreach ($eigene as $e): $wert = ltrim($e['unterordner'] . '/' . $e['datei'], '/'); ?>
      <option value="<?= h($wert) ?>"><?= h(($e['unterordner'] !== '' ? $e['unterordner'] . ' / ' : '') . $e['name']) ?> (<?= h(wann($e['geaendert'])) ?>)</option>
      <?php endforeach; ?>
    </select>
    <button class="knopf haupt" <?= $eigene ? '' : 'disabled' ?>>An alle verteilen</button>
  </form>
  <form method="post" enctype="multipart/form-data" class="zeile" style="margin-top: 10px">
    <?= csrf_feld() ?><input type="hidden" name="aktion" value="hochladen"><input type="hidden" name="klasse" value="<?= $klasseId ?>">
    <label for="datei" style="margin: 0">Oder Datei hochladen:</label>
    <input type="file" id="datei" name="datei" accept=".lyl" required>
    <button class="knopf">Hochladen und verteilen</button>
  </form>
</section>

<h2>Entwürfe der Teilnehmenden</h2>
<p class="gedaempft">Ein Klick lädt den Entwurf als .lyl herunter. In layerling findest du alle unter „Server“ › „Schüler“, nur zum Lesen.</p>
<?php if (!$teilnehmer): ?>
<p class="gedaempft">Noch niemand in dieser Klasse.</p>
<?php endif; ?>
<?php foreach ($teilnehmer as $t): $liste = entwuerfe_in(benutzer_ordner($t['kennung'])); ?>
<section class="karte">
  <div class="klasse-kopf">
    <h2 style="margin: 0"><?= h($t['spitzname']) ?></h2>
    <span class="gedaempft"><?= count($liste) ?> Entwürfe · zuletzt angemeldet <?= $t['zuletzt'] ? h(wann((int) strtotime($t['zuletzt'] . ' UTC'))) : 'noch nie' ?></span>
  </div>
  <?php if ($liste): ?>
  <div class="kacheln">
    <?php foreach ($liste as $e): ?>
    <?= kachel($e, $e['vorschau'] ? store_adresse($t['kennung'], $e, true) : null, store_adresse($t['kennung'], $e, false),
        h(wann($e['geaendert'])) . ($e['unterordner'] !== '' ? ' · ' . h($e['unterordner']) : '')) ?>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
  <p class="gedaempft">Noch keine Entwürfe.</p>
  <?php endif; ?>
</section>
<?php endforeach; ?>
<?php
fuss();
