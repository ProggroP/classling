<?php
// Class dates (date, start, optional end) and releases: course material and starter designs either right away or
// from a class date on. A file without a row in "freigabe" is released; a row ties it to a date.
// Starter designs are handed out once when their date has come (the row is then removed); course material stays
// tied to its date and is simply visible from then on.
declare(strict_types=1);

require_once __DIR__ . '/db.php';

const FREIGABE_MATERIAL = 'material';
const FREIGABE_VORLAGE = 'starter';

/** Now in local time, in the form the dates compare in: "2027-01-13 18:00". */
function jetzt_lokal(): string
{
    return date('Y-m-d H:i');
}

/** Dates of a class, earliest first. Each: id, datum (Y-m-d), beginn (H:i), ende (H:i or null), zeit (sort key). */
function termine(int $klasseId): array
{
    $stmt = db()->prepare("SELECT id, datum, beginn, ende, datum || ' ' || beginn AS zeit FROM termin
        WHERE klasse_id = ? ORDER BY datum, beginn");
    $stmt->execute([$klasseId]);
    return $stmt->fetchAll();
}

/** Dates that have not begun yet. */
function kommende_termine(int $klasseId): array
{
    return array_values(array_filter(termine($klasseId), static fn(array $t): bool => $t['zeit'] > jetzt_lokal()));
}

/** A date for people: "Wed 13.01.2027, 18:00–20:00" (format and weekdays from the language file). */
function termin_text(array $t, bool $mitEnde = true): string
{
    $zeit = (int) strtotime($t['datum'] . ' 12:00');
    $tage = explode(',', t('date.weekdays'));
    $tag = $tage[(int) date('N', $zeit) - 1] ?? '';
    $text = trim($tag . ' ' . date(t('date.format'), $zeit)) . ', ' . $t['beginn'];
    return $text . ($mitEnde && !empty($t['ende']) ? '–' . $t['ende'] : '');
}

/** Checks form input for a date; returns [datum, beginn, ende|null] or an error text. */
function termin_eingabe(string $datum, string $beginn, string $ende): array|string
{
    $d = DateTime::createFromFormat('!Y-m-d', $datum);
    if ($d === false || $d->format('Y-m-d') !== $datum) {
        return t('dates.bad_date');
    }
    $uhr = static fn(string $s): bool => (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $s);
    // Browsers may send seconds ("18:00:00").
    $beginn = substr($beginn, 0, 5);
    $ende = substr($ende, 0, 5);
    if (!$uhr($beginn)) {
        return t('dates.bad_time');
    }
    if ($ende !== '' && (!$uhr($ende) || $ende <= $beginn)) {
        return t('dates.bad_end');
    }
    return [$datum, $beginn, $ende === '' ? null : $ende];
}

/** One date of a class, or null. */
function termin(int $klasseId, int $terminId): ?array
{
    foreach (termine($klasseId) as $t) {
        if ((int) $t['id'] === $terminId) {
            return $t;
        }
    }
    return null;
}

/** Releases of one kind for a class: file name => date row (with "zeit"). Only files tied to a date appear. */
function freigaben(int $klasseId, string $art): array
{
    $stmt = db()->prepare("SELECT f.datei, t.id, t.datum, t.beginn, t.ende, t.datum || ' ' || t.beginn AS zeit
        FROM freigabe f JOIN termin t ON t.id = f.termin_id WHERE f.klasse_id = ? AND f.art = ?");
    $stmt->execute([$klasseId, $art]);
    $liste = [];
    foreach ($stmt->fetchAll() as $z) {
        $liste[$z['datei']] = $z;
    }
    return $liste;
}

/** Ties a file to a date, or with null releases it right away. */
function freigabe_setzen(int $klasseId, string $art, string $datei, ?int $terminId): void
{
    db()->prepare('DELETE FROM freigabe WHERE klasse_id = ? AND art = ? AND datei = ?')->execute([$klasseId, $art, $datei]);
    if ($terminId !== null) {
        db()->prepare('INSERT INTO freigabe (klasse_id, art, datei, termin_id) VALUES (?, ?, ?, ?)')
            ->execute([$klasseId, $art, $datei, $terminId]);
    }
}

/** True when the file is released: no date, or its date has begun. */
function freigegeben(array $freigaben, string $datei): bool
{
    return !isset($freigaben[$datei]) || $freigaben[$datei]['zeit'] <= jetzt_lokal();
}

/**
 * Date id from a release choice in a form: "" means right away, otherwise one of the class's dates that has not
 * begun yet (a past one would mean right away anyway). Returns [id|null, error text|null].
 */
function freigabe_wahl(int $klasseId, string $wahl): array
{
    if ($wahl === '' || $wahl === 'now') {
        return [null, null];
    }
    $t = termin($klasseId, (int) $wahl);
    if ($t === null) {
        return [null, t('dates.unknown')];
    }
    return [$t['zeit'] > jetzt_lokal() ? (int) $t['id'] : null, null];
}

/**
 * Options of a release choice: right away, then every date that has not begun. A date already chosen stays in the
 * list even when it has begun, so that the form shows what is set.
 */
function freigabe_optionen(int $klasseId, ?int $gewaehlt): string
{
    $html = '<option value="now">' . th('release.now') . '</option>';
    foreach (termine($klasseId) as $t) {
        $ist = $gewaehlt !== null && (int) $t['id'] === $gewaehlt;
        if ($t['zeit'] > jetzt_lokal() || $ist) {
            $html .= '<option value="' . (int) $t['id'] . '"' . ($ist ? ' selected' : '') . '>'
                . th('release.from', ['date' => termin_text($t, false)]) . '</option>';
        }
    }
    return $html;
}

/**
 * Hands out the starter designs whose date has come, to every participant of the class, once. Called on the pages
 * participants and teachers use and by the store.php wrapper, so the designs are there when the class begins.
 */
function faellige_vorlagen_verteilen(int $klasseId): void
{
    $stmt = db()->prepare("SELECT f.datei FROM freigabe f JOIN termin t ON t.id = f.termin_id
        WHERE f.klasse_id = ? AND f.art = ? AND t.datum || ' ' || t.beginn <= ?");
    $stmt->execute([$klasseId, FREIGABE_VORLAGE, jetzt_lokal()]);
    $faellig = $stmt->fetchAll(PDO::FETCH_COLUMN);
    if ($faellig === []) {
        return;
    }
    require_once __DIR__ . '/designs.php';
    $teilnehmer = db()->prepare('SELECT kennung FROM teilnehmer WHERE klasse_id = ?');
    $teilnehmer->execute([$klasseId]);
    $kennungen = $teilnehmer->fetchAll(PDO::FETCH_COLUMN);
    $loeschen = db()->prepare('DELETE FROM freigabe WHERE klasse_id = ? AND art = ? AND datei = ?');
    foreach ($faellig as $datei) {
        // Whoever removes the row hands the design out; a second request at the same moment finds nothing.
        $loeschen->execute([$klasseId, FREIGABE_VORLAGE, $datei]);
        if ($loeschen->rowCount() === 0) {
            continue;
        }
        $quelle = vorlagen_ordner($klasseId) . DIRECTORY_SEPARATOR . $datei;
        if (!is_file($quelle)) {
            continue;
        }
        foreach ($kennungen as $kennung) {
            entwurf_kopieren($quelle, benutzer_ordner($kennung));
        }
    }
}

/**
 * Removes a date. Refused (error text) while files wait for it; files tied to a date that has passed are visible
 * already and simply lose the tie.
 */
function termin_loeschen(int $klasseId, int $terminId): ?string
{
    $t = termin($klasseId, $terminId);
    if ($t === null) {
        return t('dates.unknown');
    }
    $stmt = db()->prepare('SELECT COUNT(*) FROM freigabe WHERE klasse_id = ? AND termin_id = ?');
    $stmt->execute([$klasseId, $terminId]);
    $wartend = (int) $stmt->fetchColumn();
    if ($wartend > 0 && $t['zeit'] > jetzt_lokal()) {
        return t('dates.still_used', ['n' => $wartend]);
    }
    db()->prepare('DELETE FROM freigabe WHERE klasse_id = ? AND termin_id = ?')->execute([$klasseId, $terminId]);
    db()->prepare('DELETE FROM termin WHERE id = ? AND klasse_id = ?')->execute([$terminId, $klasseId]);
    return null;
}
