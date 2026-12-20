<?php
// Course material: files a teacher puts up for one class (handouts, PDFs, models). Kept in data/materials/<class>/,
// outside the web root, and handed out only by material.php to the class's own participants and its teacher.
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

/** Folder that keeps the course material of a class. */
function material_ordner(int $klasseId): string
{
    return KURS_DATEN . DIRECTORY_SEPARATOR . 'materials' . DIRECTORY_SEPARATOR . $klasseId;
}

/**
 * Extensions that are never accepted: anything a web server might run if the data folder were ever reachable,
 * and server settings files.
 */
const MATERIAL_VERBOTEN = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'phps', 'cgi', 'pl',
    'py', 'sh', 'asp', 'aspx', 'jsp', 'shtml', 'htaccess', 'htpasswd', 'ini'];

/**
 * Safe file name for the material folder: no path, no control or reserved characters, no leading dot,
 * at most 120 characters. Null when nothing usable is left or the extension is not allowed.
 */
function material_dateiname(string $name): ?string
{
    if (!preg_match('//u', $name)) {
        // Not UTF-8 (an old client sending its own code page): keep the file, replace the odd characters.
        $name = preg_replace('/[\x80-\xff]/', '_', $name) ?? '';
    }
    $name = basename(str_replace('\\', '/', $name));
    $name = preg_replace('/[<>:"\/\\\\|?*\x00-\x1f\x7f]/u', '_', $name) ?? '';
    $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
    $name = ltrim($name, '. ');
    if ($name === '') {
        return null;
    }
    $endung = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
    if (in_array($endung, MATERIAL_VERBOTEN, true)) {
        return null;
    }
    if (strlen($name) > 120) {
        // Shorten the stem and keep the extension. Counted in bytes (file systems allow 255), cut on whole characters.
        $rest = $endung !== '' ? '.' . pathinfo($name, PATHINFO_EXTENSION) : '';
        $stamm = (string) pathinfo($name, PATHINFO_FILENAME);
        while (strlen($stamm) > 120 - strlen($rest)) {
            $stamm = (string) preg_replace('/.$/su', '', $stamm);
        }
        $name = rtrim($stamm) . $rest;
    }
    return $name;
}

/** Course material of a class, sorted by name. Each entry: datei (file name), groesse (bytes), geaendert (Unix time). */
function material_liste(int $klasseId): array
{
    $ordner = material_ordner($klasseId);
    $liste = [];
    foreach (is_dir($ordner) ? scandir($ordner) ?: [] : [] as $eintrag) {
        $voll = $ordner . DIRECTORY_SEPARATOR . $eintrag;
        if ($eintrag[0] === '.' || !is_file($voll) || is_link($voll)) {
            continue;
        }
        $liste[] = ['datei' => $eintrag, 'groesse' => (int) filesize($voll), 'geaendert' => (int) filemtime($voll)];
    }
    usort($liste, static fn(array $a, array $b): int => strnatcasecmp($a['datei'], $b['datei']));
    return $liste;
}

/** Course material the participants of a class see: without the files still waiting for a class date. */
function material_sichtbar(int $klasseId): array
{
    require_once __DIR__ . '/termine.php';
    $freigaben = freigaben($klasseId, FREIGABE_MATERIAL);
    return array_values(array_filter(material_liste($klasseId), static fn(array $m): bool => freigegeben($freigaben, $m['datei'])));
}

/** Full path of one material file, or null when the class has no such file. */
function material_pfad(int $klasseId, string $datei): ?string
{
    foreach (material_liste($klasseId) as $m) {
        if ($m['datei'] === $datei) {
            return material_ordner($klasseId) . DIRECTORY_SEPARATOR . $datei;
        }
    }
    return null;
}

/** Address of material.php for one file. */
function material_adresse(int $klasseId, string $datei): string
{
    return KURS_APP_PFAD . 'material.php?' . http_build_query(['class' => $klasseId, 'file' => $datei]);
}

/** File size for people: "830 KB", "4.2 MB". */
function groesse_text(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    if ($bytes < 1024 * 1024) {
        return max(1, (int) round($bytes / 1024)) . ' KB';
    }
    return number_format($bytes / 1024 / 1024, $bytes < 10 * 1024 * 1024 ? 1 : 0) . ' MB';
}

/** Removes a folder with everything in it (starters and material of a deleted class). */
function ordner_entfernen(string $ordner): void
{
    if (!is_dir($ordner) || is_link($ordner)) {
        return;
    }
    foreach (scandir($ordner) ?: [] as $eintrag) {
        if ($eintrag === '.' || $eintrag === '..') {
            continue;
        }
        $voll = $ordner . DIRECTORY_SEPARATOR . $eintrag;
        is_dir($voll) && !is_link($voll) ? ordner_entfernen($voll) : @unlink($voll);
    }
    @rmdir($ordner);
}
