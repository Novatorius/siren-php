<?php

declare(strict_types=1);

/**
 * Copies the Siren recipe contract from a checkout, or from a raw GitHub URL
 * pinned to a supplied commit. The commit is recorded next to the copy.
 *
 * Usage:
 *   php scripts/sync-recipe-schema.php --source=/path/to/siren-checkout
 *   php scripts/sync-recipe-schema.php --commit=<40-character-git-sha>
 */

const SCHEMA_RELATIVE_PATH = 'lib/Recipes/Core/recipe.schema.json';

$options = getopt('', ['source::', 'commit::']);
$root = dirname(__DIR__);
$source = $options['source'] ?? null;
$commit = $options['commit'] ?? null;

if (is_string($source) && $source !== '') {
    $sourcePath = is_dir($source)
        ? rtrim($source, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . SCHEMA_RELATIVE_PATH
        : $source;

    if (!is_file($sourcePath)) {
        fwrite(STDERR, "Recipe schema source does not exist: {$sourcePath}\n");
        exit(1);
    }

    if (!is_string($commit) || $commit === '') {
        $checkout = is_dir($source) ? $source : dirname(dirname(dirname(dirname($source))));
        $command = 'git -C ' . escapeshellarg($checkout) . ' rev-parse HEAD';
        $detected = trim((string) shell_exec($command));
        $commit = $detected !== '' ? $detected : null;
    }

    $contents = file_get_contents($sourcePath);
} elseif (is_string($commit) && $commit !== '') {
    $url = 'https://raw.githubusercontent.com/Novatorius/siren/' . rawurlencode($commit) . '/' . SCHEMA_RELATIVE_PATH;
    $contents = file_get_contents($url);
} else {
    fwrite(STDERR, "Pass --source=<Siren checkout or schema file> or --commit=<pinned Git commit>.\n");
    exit(1);
}

if ($contents === false || json_decode($contents, true) === null) {
    fwrite(STDERR, "Could not read a valid recipe JSON Schema.\n");
    exit(1);
}

if (!is_string($commit) || preg_match('/^[0-9a-f]{7,64}$/i', $commit) !== 1) {
    fwrite(STDERR, "The recipe schema source must have a pinned Git commit. Pass --commit when the source is a file.\n");
    exit(1);
}

$schemaPath = $root . '/schema/recipe.schema.json';
$commitPath = $root . '/schema/recipe.schema.commit';

if (!is_dir(dirname($schemaPath)) && !mkdir(dirname($schemaPath), 0777, true) && !is_dir(dirname($schemaPath))) {
    throw new RuntimeException('Could not create the schema directory.');
}

file_put_contents($schemaPath, $contents);
file_put_contents($commitPath, $commit . "\n");

fwrite(STDOUT, "Synced recipe schema at {$commit}.\n");
