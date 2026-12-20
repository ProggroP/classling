<?php
// Editor profile per class (layerling's "editor profiles"): which layout participants get, simple or full, and
// optionally which ribbon tools are shown. server/index.php puts it into layerling's start page.
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/** Modes a teacher can choose: '' leaves it to the browser (layerling's own switch). */
const EDITOR_MODI = ['', 'simple', 'full'];

/**
 * Checks the advanced part a teacher typed (JSON with "tools" and/or "enlargeInSimpleMode", as in layerling's
 * README, "Editor profiles"). Returns the cleaned JSON ('' for nothing) or an error text in an array.
 */
function profil_extra_pruefen(string $eingabe): string|array
{
    $eingabe = trim($eingabe);
    if ($eingabe === '') {
        return '';
    }
    $daten = json_decode($eingabe, true);
    if (!is_array($daten) || array_is_list($daten)) {
        return [t('profile.bad_json')];
    }
    $sauber = [];
    if (isset($daten['tools'])) {
        if (!is_array($daten['tools']) || ($daten['tools'] !== [] && array_is_list($daten['tools']))) {
            return [t('profile.bad_json')];
        }
        $sauber['tools'] = $daten['tools'];
    }
    if (isset($daten['enlargeInSimpleMode'])) {
        if (!is_bool($daten['enlargeInSimpleMode'])) {
            return [t('profile.bad_json')];
        }
        $sauber['enlargeInSimpleMode'] = $daten['enlargeInSimpleMode'];
    }
    if ($sauber === []) {
        return [t('profile.bad_json')];
    }
    $json = (string) json_encode($sauber, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    // layerling reads at most 32 KB.
    return strlen($json) > 30000 ? [t('profile.too_long')] : $json;
}

/** The profile of a class as JSON for layerling, or null when the class sets nothing. */
function klassen_profil(int $klasseId): ?string
{
    $stmt = db()->prepare('SELECT editor_modus, editor_extra FROM klasse WHERE id = ?');
    $stmt->execute([$klasseId]);
    $k = $stmt->fetch();
    if (!$k || ($k['editor_modus'] === '' && $k['editor_extra'] === '')) {
        return null;
    }
    $profil = ['version' => 1];
    if (in_array($k['editor_modus'], ['simple', 'full'], true)) {
        $profil['base'] = $k['editor_modus'];
    }
    $extra = $k['editor_extra'] !== '' ? json_decode($k['editor_extra'], true) : [];
    $profil += is_array($extra) ? $extra : [];
    $profil['tools'] ??= new stdClass();
    // As layerling asks: no literal "<" in the script element, so that "</script>" cannot end it early.
    return str_replace('<', '\u003c', (string) json_encode($profil, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}
