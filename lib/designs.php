<?php
// Reads and copies designs in the server folder, directly in the file system. The naming rules for previews
// follow layerling's store.php (revision_for, thumbnail_path), so that layerling finds the images again.
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

const KURS_VORSCHAU_ORDNER = '.thumbnails';

/** Folder of a user (kennung) in the server folder. */
function benutzer_ordner(string $kennung): string
{
    return KURS_ENTWUERFE . DIRECTORY_SEPARATOR . '.users' . DIRECTORY_SEPARATOR . $kennung;
}

/** Folder that keeps the starter designs of a class. */
function vorlagen_ordner(int $klasseId): string
{
    return KURS_DATEN . DIRECTORY_SEPARATOR . 'starters' . DIRECTORY_SEPARATOR . $klasseId;
}

/** As in store.php: size and modification time in microseconds, hexadecimal. */
function revision(string $datei): string
{
    clearstatcache(true, $datei);
    $stat = stat($datei);
    return dechex($stat['size']) . '-' . dechex((int) round($stat['mtime'] * 1000000));
}

/** Preview of a file: the exact one, otherwise one with the same size (like store.php find_thumbnail). */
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
 * All designs below a folder, subfolders included (down to depth 4), newest first.
 * Each entry: name, datei (file), unterordner (subfolder, '' or 'a/b'), geaendert (Unix time), groesse (size),
 * revision, vorschau (has a preview, bool).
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

/** Address at which store.php gives a teacher the preview or file of a participant's design. */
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

/** Roughly checks whether a file is a layerling design (ZIP with project.json, like store.php looks_like_lyl). */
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
 * Copies a design with its preview into a folder. An existing file of the same name stays untouched
 * (the participant's work comes first). Returns true when it copied.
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

/** Starter designs of a class (files in its starters folder). */
function vorlagen(int $klasseId): array
{
    return entwuerfe_in(vorlagen_ordner($klasseId));
}

/** Gives a participant every starter design of their class they do not have yet. Returns how many were copied. */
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
