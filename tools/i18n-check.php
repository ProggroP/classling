<?php
// Checks the translations in lang/ against the code. Run: php tools/i18n-check.php
// Exit code 1 on errors (used by the GitHub workflow on every pull request).
//
// Errors:   invalid JSON, a key used in the code but missing in en.json, placeholders that differ
//           from en.json, unknown keys in a translation, a file name that is not a language code.
// Warnings: keys missing in a translation (English is shown instead), keys in en.json unused by the code.
declare(strict_types=1);

$root = dirname(__DIR__);
$langDir = $root . '/lang';
$errors = 0;
$warnings = 0;

function report(string $level, string $text): void
{
    global $errors, $warnings;
    $level === 'ERROR' ? $errors++ : $warnings++;
    echo str_pad($level, 8) . $text . PHP_EOL;
}

function placeholders(string $text): array
{
    preg_match_all('/\{([a-z_]+)\}/', $text, $m);
    $list = array_unique($m[1]);
    sort($list);
    return $list;
}

function load(string $file): ?array
{
    $data = json_decode((string) file_get_contents($file), true);
    if (!is_array($data)) {
        report('ERROR', basename($file) . ': not valid JSON (' . json_last_error_msg() . ')');
        return null;
    }
    foreach ($data as $key => $value) {
        if (!is_string($value)) {
            report('ERROR', basename($file) . ": \"{$key}\" must be a string");
        }
    }
    return $data;
}

// Keys used in the code: t('…') and th('…'), also inside ternaries like th($x ? 'a' : 'b').
$used = [];
$maybe = [];
$files = array_merge(glob($root . '/app/*.php') ?: [], glob($root . '/lib/*.php') ?: []);
foreach ($files as $file) {
    $code = (string) file_get_contents($file);
    preg_match_all("/\\bth?\\(\\s*(?:[^()'\"]*\\?\\s*)?'([a-z0-9_.]+)'(?:\\s*:\\s*'([a-z0-9_.]+)')?/", $code, $m, PREG_SET_ORDER);
    foreach ($m as $hit) {
        $used[$hit[1]] = true;
        if (!empty($hit[2])) {
            $used[$hit[2]] = true;
        }
    }
    // Keys chosen in an array, e.g. 'aktiv' => $k['aktiv'] ? 'teacher.pause' : 'teacher.reopen'
    preg_match_all("/\\?\\s*'([a-z]+\\.[a-z0-9_.]+)'\\s*:\\s*'([a-z]+\\.[a-z0-9_.]+)'/", $code, $m2, PREG_SET_ORDER);
    foreach ($m2 as $hit) {
        $used[$hit[1]] = $used[$hit[2]] = true;
    }
    // Keys as array values ('code_neu' => 'teacher.new_code_button'); checked against the prefixes below,
    // so that file names like 'classling.sqlite' do not count.
    preg_match_all("/=>\\s*'([a-z]+\\.[a-z0-9_.]+)'/", $code, $m3);
    foreach ($m3[1] as $key) {
        $maybe[$key] = true;
    }
}

$en = load($langDir . '/en.json');
if ($en === null) {
    exit(1);
}
$prefixes = [];
foreach (array_keys($en) as $key) {
    $prefixes[strtok($key, '.')] = true;
}
foreach (array_keys($maybe) as $key) {
    if (isset($prefixes[strtok($key, '.')])) {
        $used[$key] = true;
    }
}
foreach (array_keys($used) as $key) {
    if (!array_key_exists($key, $en)) {
        report('ERROR', "en.json: \"{$key}\" is used in the code but missing");
    }
}
foreach (array_keys($en) as $key) {
    if ($key[0] !== '_' && !isset($used[$key])) {
        report('WARN', "en.json: \"{$key}\" is not used in the code");
    }
}

foreach (glob($langDir . '/*.json') ?: [] as $file) {
    $code = basename($file, '.json');
    if ($code === 'en') {
        continue;
    }
    if (!preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,4})?$/', $code)) {
        report('ERROR', basename($file) . ': file name must be a lowercase language code like de, fr or pt-br');
        continue;
    }
    $tr = load($file);
    if ($tr === null) {
        continue;
    }
    if (empty($tr['_language'])) {
        report('ERROR', "{$code}.json: \"_language\" (the language's own name) is missing");
    }
    $missing = 0;
    foreach ($en as $key => $text) {
        if ($key[0] === '_') {
            continue;
        }
        if (!array_key_exists($key, $tr)) {
            $missing++;
            continue;
        }
        if (is_string($text) && is_string($tr[$key]) && placeholders($text) !== placeholders($tr[$key])) {
            report('ERROR', "{$code}.json: \"{$key}\" must use the placeholders {" . implode('}, {', placeholders($text)) . '}');
        }
    }
    foreach (array_keys($tr) as $key) {
        if ($key[0] !== '_' && !array_key_exists($key, $en)) {
            report('ERROR', "{$code}.json: \"{$key}\" does not exist in en.json");
        }
    }
    $total = count(array_filter(array_keys($en), static fn ($k) => $k[0] !== '_'));
    if ($missing > 0) {
        report('WARN', "{$code}.json: {$missing} of {$total} texts missing, English is shown instead");
    } else {
        echo "ok      {$code}.json: all {$total} texts translated" . PHP_EOL;
    }
}

echo PHP_EOL . "{$errors} errors, {$warnings} warnings" . PHP_EOL;
exit($errors > 0 ? 1 : 0);
