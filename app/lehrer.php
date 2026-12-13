<?php
// Kursleitung: Klassen anlegen, Codes verwalten, Teilnehmende eintragen.
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/layout.php';

$wer = lehrer_pflicht();
$fehler = null;

/** Klasse der angemeldeten Lehrkraft oder Abbruch. */
function eigene_klasse(int $lehrerId, int $klasseId): array
{
    $stmt = db()->prepare('SELECT * FROM klasse WHERE id = ? AND lehrer_id = ?');
    $stmt->execute([$klasseId, $lehrerId]);
    $k = $stmt->fetch();
    if (!$k) {
        http_response_code(404);
        exit('Diese Klasse gibt es nicht.');
    }
    return $k;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_pruefen();
    $aktion = (string) ($_POST['aktion'] ?? '');
    $klasseId = (int) ($_POST['klasse'] ?? 0);

    switch ($aktion) {
        case 'klasse_neu':
            $name = trim((string) ($_POST['name'] ?? ''));
            if ($name === '' || zeichen($name) > 60) {
                $fehler = 'Bitte einen Klassennamen angeben (bis 60 Zeichen).';
                break;
            }
            $code = neuer_klassencode();
            db()->prepare('INSERT INTO klasse (lehrer_id, name, code, selbst_beitreten) VALUES (?, ?, ?, ?)')
                ->execute([$wer['id'], $name, $code, isset($_POST['selbst']) ? 1 : 0]);
            meldung("Klasse „{$name}“ angelegt, Code {$code}.");
            umleiten('lehrer.php#klasse-' . db()->lastInsertId());

        case 'teilnehmer_neu':
            $k = eigene_klasse($wer['id'], $klasseId);
            $namen = preg_split('/[\r\n,;]+/', (string) ($_POST['namen'] ?? '')) ?: [];
            $neu = [];
            $probleme = [];
            foreach ($namen as $roh) {
                $spitzname = trim(preg_replace('/\s+/u', ' ', $roh) ?? '');
                if ($spitzname === '') {
                    continue;
                }
                $problem = spitzname_problem($spitzname);
                if ($problem !== null) {
                    $probleme[] = "„{$spitzname}“: {$problem}";
                    continue;
                }
                $stmt = db()->prepare('SELECT 1 FROM teilnehmer WHERE klasse_id = ? AND spitzname = ? COLLATE NOCASE');
                $stmt->execute([$k['id'], $spitzname]);
                if ($stmt->fetchColumn()) {
                    $probleme[] = "„{$spitzname}“ gibt es in dieser Klasse schon.";
                    continue;
                }
                teilnehmer_anlegen((int) $k['id'], $k['code'], $spitzname);
                $neu[] = $spitzname;
            }
            if ($probleme) {
                $fehler = implode(' ', $probleme);
                if ($neu) {
                    $fehler = 'Eingetragen: ' . implode(', ', $neu) . '. Nicht eingetragen: ' . $fehler;
                }
                break;
            }
            meldung($neu ? count($neu) . ' eingetragen: ' . implode(', ', $neu) . '.' : 'Keine Namen angegeben.');
            umleiten('lehrer.php#klasse-' . $k['id']);

        case 'teilnehmer_weg':
            $k = eigene_klasse($wer['id'], $klasseId);
            $stmt = db()->prepare('SELECT spitzname FROM teilnehmer WHERE id = ? AND klasse_id = ?');
            $stmt->execute([(int) ($_POST['teilnehmer'] ?? 0), $k['id']]);
            $spitzname = $stmt->fetchColumn();
            if ($spitzname !== false) {
                db()->prepare('DELETE FROM teilnehmer WHERE id = ? AND klasse_id = ?')
                    ->execute([(int) $_POST['teilnehmer'], $k['id']]);
                meldung("„{$spitzname}“ entfernt. Die Entwürfe bleiben auf dem Server.");
            }
            umleiten('lehrer.php#klasse-' . $k['id']);

        case 'aktiv':
            $k = eigene_klasse($wer['id'], $klasseId);
            db()->prepare('UPDATE klasse SET aktiv = 1 - aktiv WHERE id = ?')->execute([$k['id']]);
            meldung($k['aktiv'] ? "„{$k['name']}“ ruht: niemand aus der Klasse kann sich anmelden." : "„{$k['name']}“ ist wieder offen.");
            umleiten('lehrer.php#klasse-' . $k['id']);

        case 'selbst':
            $k = eigene_klasse($wer['id'], $klasseId);
            db()->prepare('UPDATE klasse SET selbst_beitreten = 1 - selbst_beitreten WHERE id = ?')->execute([$k['id']]);
            umleiten('lehrer.php#klasse-' . $k['id']);

        case 'code_neu':
            $k = eigene_klasse($wer['id'], $klasseId);
            $code = neuer_klassencode();
            db()->prepare('UPDATE klasse SET code = ? WHERE id = ?')->execute([$code, $k['id']]);
            meldung("Neuer Code für „{$k['name']}“: {$code}. Der alte gilt nicht mehr.");
            umleiten('lehrer.php#klasse-' . $k['id']);

        case 'klasse_weg':
            $k = eigene_klasse($wer['id'], $klasseId);
            db()->prepare('DELETE FROM klasse WHERE id = ?')->execute([$k['id']]);
            meldung("Klasse „{$k['name']}“ gelöscht. Die Entwürfe der Teilnehmenden bleiben auf dem Server.");
            umleiten('lehrer.php');

        default:
            http_response_code(400);
            exit('Unbekannte Aktion.');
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

kopf('Kursleitung', $wer);
?>
<div class="zeile" style="justify-content: space-between">
  <h1>Meine Klassen</h1>
  <a class="knopf haupt" href="<?= KURS_APP_PFAD ?>weiter.php">layerling öffnen</a>
</div>
<p class="gedaempft">In layerling findest du im Tab „Server“ den Ordner „Schüler“ mit allen Entwürfen, nur zum Lesen.</p>
<?php if ($fehler !== null): ?>
<div class="hinweis fehler"><?= h($fehler) ?></div>
<?php endif; ?>

<form method="post" class="karte">
  <?= csrf_feld() ?>
  <input type="hidden" name="aktion" value="klasse_neu">
  <label for="name">Neue Klasse</label>
  <div class="zeile">
    <input type="text" id="name" name="name" maxlength="60" placeholder="z. B. VHS 3D-Druck Herbst 2026" required>
    <button class="knopf haupt">Anlegen</button>
  </div>
  <label class="haken"><input type="checkbox" name="selbst"> Teilnehmende dürfen sich mit dem Code selbst einen Spitznamen geben</label>
</form>

<?php foreach ($klassen as $k): $tn = $teilnehmerJeKlasse[$k['id']]; ?>
<details class="karte klasse <?= $k['aktiv'] ? '' : 'ruht' ?>" id="klasse-<?= (int) $k['id'] ?>"<?= count($klassen) === 1 ? ' open' : '' ?>>
  <summary class="klasse-kopf">
    <span class="pfeil" aria-hidden="true"></span>
    <span class="klasse-titel">
      <h2><?= h($k['name']) ?><?= $k['aktiv'] ? '' : ' (ruht)' ?></h2>
      <span class="gedaempft"><?= count($tn) ?> Teilnehmende · <?= $k['selbst_beitreten'] ? 'Selbst beitreten erlaubt' : 'Nur eingetragene Spitznamen' ?></span>
    </span>
    <span class="code-anzeige" title="Klassencode"><?= h($k['code']) ?></span>
  </summary>
  <div class="klasse-inhalt">

  <div class="zeile">
    <a class="knopf haupt" href="<?= KURS_APP_PFAD ?>klasse.php?id=<?= (int) $k['id'] ?>">Entwürfe &amp; Startentwürfe</a>
    <?php foreach ([
        'aktiv'   => $k['aktiv'] ? 'Ruhen lassen' : 'Wieder öffnen',
        'selbst'  => $k['selbst_beitreten'] ? 'Selbst beitreten verbieten' : 'Selbst beitreten erlauben',
        'code_neu'=> 'Neuer Code',
    ] as $aktion => $text): ?>
    <form method="post"><?= csrf_feld() ?><input type="hidden" name="aktion" value="<?= $aktion ?>"><input type="hidden" name="klasse" value="<?= (int) $k['id'] ?>"><button class="knopf"><?= h($text) ?></button></form>
    <?php endforeach; ?>
    <form method="post" onsubmit="return confirm('Klasse „<?= h(addslashes($k['name'])) ?>“ löschen? Die Teilnehmenden können sich danach nicht mehr anmelden. Ihre Entwürfe bleiben auf dem Server.')"><?= csrf_feld() ?><input type="hidden" name="aktion" value="klasse_weg"><input type="hidden" name="klasse" value="<?= (int) $k['id'] ?>"><button class="knopf leise gefahr">Klasse löschen</button></form>
  </div>

  <form method="post">
    <?= csrf_feld() ?>
    <input type="hidden" name="aktion" value="teilnehmer_neu">
    <input type="hidden" name="klasse" value="<?= (int) $k['id'] ?>">
    <label for="namen-<?= (int) $k['id'] ?>">Teilnehmende eintragen (Spitznamen, durch Komma getrennt)</label>
    <div class="zeile">
      <input type="text" id="namen-<?= (int) $k['id'] ?>" name="namen" placeholder="Anna, Ben, Carla">
      <button class="knopf">Eintragen</button>
    </div>
  </form>

  <?php if ($tn): ?>
  <table>
    <thead><tr><th>Spitzname</th><th>Zuletzt angemeldet</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($tn as $t): ?>
      <tr>
        <td><?= h($t['spitzname']) ?></td>
        <td class="gedaempft"><?= $t['zuletzt'] ? h(date('d.m.Y H:i', strtotime($t['zuletzt'] . ' UTC'))) : 'noch nie' ?></td>
        <td style="text-align: right">
          <form method="post" onsubmit="return confirm('„<?= h(addslashes($t['spitzname'])) ?>“ entfernen? Die Entwürfe bleiben auf dem Server.')"><?= csrf_feld() ?><input type="hidden" name="aktion" value="teilnehmer_weg"><input type="hidden" name="klasse" value="<?= (int) $k['id'] ?>"><input type="hidden" name="teilnehmer" value="<?= (int) $t['id'] ?>"><button class="knopf leise gefahr">Entfernen</button></form>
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
// Nach einer Aktion (Adresse endet auf #klasse-N) diese Klasse aufgeklappt zeigen.
(function () {
  var d = location.hash && document.getElementById(location.hash.slice(1));
  if (d && d.tagName === 'DETAILS') { d.open = true; d.scrollIntoView({ block: 'start' }); }
  // Beim Auf- und Zuklappen die Adresse mitführen, damit Neuladen den Zustand behält.
  document.querySelectorAll('details.klasse').forEach(function (k) {
    k.addEventListener('toggle', function () {
      if (k.open) { history.replaceState(null, '', '#' + k.id); }
      else if (location.hash === '#' + k.id) { history.replaceState(null, '', location.pathname); }
    });
  });
})();
</script>

<?php if (!$klassen): ?>
<p class="gedaempft" style="margin-top: 20px">Noch keine Klassen. Leg oben die erste an.</p>
<?php endif; ?>
<?php
fuss();
