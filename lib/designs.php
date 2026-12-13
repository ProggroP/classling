<?php
// Entwürfe im Server-Ordner lesen und kopieren, direkt im Dateisystem. Die Namensregeln für Vorschaubilder
// folgen layerlings store.php (revision_for, thumbnail_path), damit layerling die Bilder wiederfindet.
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

const KURS_VORSCHAU_ORDNER = '.thumbnails';

/** Ordner einer Kennung im Server-Ordner. */
function benutzer_ordner(string $kennung): string
{
    return KURS_ENTWUERFE . DIRECTORY_SEPARATOR . '.users' . DIRECTORY_SEPARATOR . $kennung;
}

/** Ordner, in dem die Startentwürfe einer Klasse aufbewahrt werden. */
function vorlagen_ordner(int $klasseId): string
{
    return KURS_DATEN . DIRECTORY_SEPARATOR . 'vorlagen' . DIRECTORY_SEPARATOR . $klasseId;
}

/** Wie store.php: Größe und Änderungszeit in Mikrosekunden, hexadezimal. */
function revision(string $datei): string
{
    clearstatcache(true, $datei);
    $stat = stat($datei);
    return dechex($stat['size']) . '-' . dechex((int) round($stat['mtime'] * 1000000));
}

/** Vorschaubild zu einer Datei: genau passend, sonst eines mit gleicher Größe (wie store.php find_thumbnail). */
function vorschau_datei(string $ordner, string $name): ?string
{
    $voll = $ordner . DIRECTORY_SEPARATOR . $name;
    $genau = $ordner . DIRECTORY_SEPARATOR . KURS_VORSCHAU_ORDNER . DIRECTORY_SEPARATOR . $name . '.' . revision($voll) . '.png';
    if (is_file($genau)) {
        return $genau;
    }
    $groesse = dechex((int) filesize($voll));
    foreach (glob($ordner . DIRECTORY_SEPARATOR . KURS_VORSCHAU_ORDNER . DIRECTORY_SEPARATOR . glob_escape($name) . '.' . $groesse . '-*.png') ?: [] as $kandidat) {
        return $kandidat;
    }
    return null;
}

function glob_escape(string $text): string
{
    return preg_replace('/([*?\[\]])/', '[$1]', $text) ?? $text;
}

/**
 * Alle Entwürfe unter einem Ordner, auch in Unterordnern (bis Tiefe 4), neueste zuerst.
 * Jeder Eintrag: name, datei, unterordner ('' oder 'a/b'), geaendert (Unix-Zeit), groesse, revision, vorschau (bool).
 */
function entwuerfe_in(string $ordner, string $unterordner = '', int $tiefe = 0): array
{
    $ergebnis = [];
    $pfad = $unterordner === '' ? $ordner : $ordner . DIRECTORY_SEPARATOR . $unterordner;
    if (!is_dir($pfad) || $tiefe > 4) {
        return [];
    }
    foreach (scandir($pfad) ?: [] as $eintrag) {
        if ($eintrag[0] === '.') {
            continue;
        }
        $voll = $pfad . DIRECTORY_SEPARATOR . $eintrag;
        if (is_link($voll)) {
            continue;
        }
        if (is_dir($voll)) {
            $ergebnis = array_merge($ergebnis, entwuerfe_in($ordner, ltrim($unterordner . '/' . $eintrag, '/'), $tiefe + 1));
        } elseif (preg_match('/\.(lyl|skf)$/i', $eintrag) && is_file($voll)) {
            $ergebnis[] = [
                'name'       => preg_replace('/\.(lyl|skf)$/i', '', $eintrag),
                'datei'      => $eintrag,
                'unterordner'=> $unterordner,
                'geaendert'  => (int) filemtime($voll),
                'groesse'    => (int) filesize($voll),
                'revision'   => revision($voll),
                'vorschau'   => vorschau_datei($pfad, $eintrag) !== null,
            ];
        }
    }
    usort($ergebnis, static fn(array $a, array $b): int => $b['geaendert'] <=> $a['geaendert']);
    return $ergebnis;
}

/** Adresse, unter der store.php einer Lehrkraft Bild oder Datei eines Schülerentwurfs liefert. */
function store_adresse(string $kennung, array $entwurf, bool $bild): string
{
    $pfad = '.users/' . $kennung . ($entwurf['unterordner'] !== '' ? '/' . $entwurf['unterordner'] : '');
    $query = ['path' => $pfad, 'fileName' => $entwurf['datei']];
    if ($bild) {
        $query['thumbnail'] = '1';
        $query['v'] = $entwurf['revision'];
    }
    return '/store.php?' . http_build_query($query);
}

/** Prüft grob, ob eine Datei ein layerling-Entwurf ist (ZIP mit project.json, wie store.php looks_like_lyl). */
function sieht_aus_wie_lyl(string $datei): bool
{
    $kopf = (string) file_get_contents($datei, false, null, 0, 4);
    if ($kopf !== "PK\x03\x04" && $kopf !== "PK\x05\x06") {
        return false;
    }
    if (!class_exists('ZipArchive')) {
        return true;
    }
    $zip = new ZipArchive();
    if ($zip->open($datei) !== true) {
        return false;
    }
    $ok = $zip->locateName('project.json') !== false;
    $zip->close();
    return $ok;
}

/**
 * Kopiert einen Entwurf samt Vorschaubild in einen Ordner. Eine vorhandene Datei gleichen Namens bleibt
 * unangetastet (die Arbeit der Teilnehmenden geht vor). Gibt true zurück, wenn kopiert wurde.
 */
function entwurf_kopieren(string $quelle, string $zielOrdner): bool
{
    $name = basename($quelle);
    $ziel = $zielOrdner . DIRECTORY_SEPARATOR . $name;
    if (file_exists($ziel)) {
        return false;
    }
    if (!is_dir($zielOrdner)) {
        mkdir($zielOrdner, 0770, true);
    }
    $bild = vorschau_datei(dirname($quelle), $name);
    if (!copy($quelle, $ziel)) {
        return false;
    }
    if ($bild !== null) {
        $bildOrdner = $zielOrdner . DIRECTORY_SEPARATOR . KURS_VORSCHAU_ORDNER;
        if (!is_dir($bildOrdner)) {
            mkdir($bildOrdner, 0770, true);
        }
        copy($bild, $bildOrdner . DIRECTORY_SEPARATOR . $name . '.' . revision($ziel) . '.png');
    }
    return true;
}

/** Startentwürfe einer Klasse (Dateien im Vorlagenordner). */
function vorlagen(int $klasseId): array
{
    return entwuerfe_in(vorlagen_ordner($klasseId));
}

/** Gibt einem Teilnehmer alle Startentwürfe seiner Klasse, die er noch nicht hat. Anzahl der kopierten. */
function vorlagen_geben(int $klasseId, string $kennung): int
{
    $n = 0;
    foreach (vorlagen($klasseId) as $v) {
        if (entwurf_kopieren(vorlagen_ordner($klasseId) . DIRECTORY_SEPARATOR . $v['datei'], benutzer_ordner($kennung))) {
            $n++;
        }
    }
    return $n;
}
