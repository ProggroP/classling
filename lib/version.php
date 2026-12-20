<?php
// Versions of this build: classling from its git tag, layerling from the export.
// build.sh writes both files into vendor/ (the deploy workflow does the same for release builds).
declare(strict_types=1);

/** "v1.1.0" or "v1.1.0-3-gabc1234" (built between releases); null if build.sh did not record it. */
function build_version(string $wer): ?string
{
    $datei = dirname(__DIR__) . '/vendor/' . strtoupper($wer) . '_VERSION.txt';
    $zeile = is_file($datei) ? trim((string) file_get_contents($datei)) : '';
    // Format: "<name> <version> <hash> <date>", older builds without a version: "<name> <hash> <date>".
    $teile = preg_split('/\s+/', $zeile) ?: [];
    return isset($teile[1]) && preg_match('/^v\d/', $teile[1]) ? $teile[1] : null;
}

/** "classling v1.1.0 · layerling v1.207.0", leaving out what is unknown. */
function build_versionen(): string
{
    $teile = [];
    foreach (['classling', 'layerling'] as $wer) {
        $v = build_version($wer);
        if ($v !== null) {
            $teile[] = $wer . ' ' . $v;
        }
    }
    return implode(' · ', $teile);
}
