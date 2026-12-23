<?php

declare(strict_types=1);

/**
 * Generates PHPStan aliases from the checked-in recipe JSON Schema.
 *
 * Usage:
 *   php scripts/generate-recipe-types.php
 *   php scripts/generate-recipe-types.php --check
 */

$root = dirname(__DIR__);
$schemaPath = $root . '/schema/recipe.schema.json';
$target = $root . '/src/Types/RecipeTypes.php';
$check = in_array('--check', $argv, true);
$contents = file_get_contents($schemaPath);

if ($contents === false) {
    fwrite(STDERR, "Recipe schema is missing. Run scripts/sync-recipe-schema.php first.\n");
    exit(1);
}

$schema = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
if (!is_array($schema)) {
    throw new RuntimeException('The recipe schema must decode to an object.');
}

/** @param mixed $value */
function recipeTypeLiteral(mixed $value): string
{
    if (is_string($value)) {
        return var_export($value, true);
    }

    if (is_bool($value)) {
        return $value ? 'true' : 'false';
    }

    if ($value === null) {
        return 'null';
    }

    return (string) $value;
}

function recipeTypeAlias(string $name): string
{
    $name = preg_replace('/[^A-Za-z0-9]+/', ' ', $name) ?? $name;
    $name = str_replace(' ', '', ucwords($name));

    return 'Recipe' . $name;
}

/** @param array<string, mixed> $node */
function recipeSchemaType(array $node, ?string $topLevelAlias = null): string
{
    if ($topLevelAlias !== null) {
        return $topLevelAlias;
    }

    if (isset($node['$ref']) && is_string($node['$ref']) && str_starts_with($node['$ref'], '#/$defs/')) {
        return recipeTypeAlias(substr($node['$ref'], strlen('#/$defs/')));
    }

    $declaredType = $node['type'] ?? null;
    if ($declaredType === 'object' || isset($node['properties']) || isset($node['additionalProperties'])) {
        return recipeObjectType($node);
    }

    if ($declaredType === 'array') {
        return 'list<' . recipeSchemaType(is_array($node['items'] ?? null) ? $node['items'] : []) . '>';
    }

    foreach (['oneOf', 'anyOf'] as $unionKey) {
        if (isset($node[$unionKey]) && is_array($node[$unionKey])) {
            $types = [];
            foreach ($node[$unionKey] as $part) {
                if (is_array($part)) {
                    $types[] = recipeSchemaType($part);
                }
            }

            return implode('|', array_values(array_unique($types))) ?: 'mixed';
        }
    }

    if (isset($node['if']) && is_array($node['if'])) {
        $types = [];
        foreach (['then', 'else'] as $branch) {
            if (isset($node[$branch]) && is_array($node[$branch])) {
                $types[] = recipeSchemaType($node[$branch]);
            }
        }

        return implode('|', array_values(array_unique($types))) ?: 'array<string, mixed>';
    }

    if (array_key_exists('const', $node)) {
        return recipeTypeLiteral($node['const']);
    }

    if (isset($node['enum']) && is_array($node['enum'])) {
        return implode('|', array_map('recipeTypeLiteral', $node['enum']));
    }

    $type = $declaredType;
    if (is_array($type)) {
        return implode('|', array_map(static fn (mixed $part): string => recipeSchemaType(['type' => $part]), $type));
    }

    return match ($type) {
        'string' => 'string',
        'integer' => 'int',
        'number' => 'float|int',
        'boolean' => 'bool',
        'null' => 'null',
        default => isset($node['properties']) || isset($node['additionalProperties']) ? recipeObjectType($node) : 'mixed',
    };
}

/** @param array<string, mixed> $node */
function recipeObjectType(array $node): string
{
    $properties = is_array($node['properties'] ?? null) ? $node['properties'] : [];
    $additional = $node['additionalProperties'] ?? true;

    if ($properties === []) {
        if ($additional === false) {
            return 'array{}';
        }

        return 'array<string, ' . (is_array($additional) ? recipeSchemaType($additional) : 'mixed') . '>';
    }

    // Listed properties always get a shape. JSON Schema allows extra keys
    // unless additionalProperties is false, and PHPStan's shapes tolerate them.
    $required = array_flip(is_array($node['required'] ?? null) ? $node['required'] : []);
    $fields = [];
    foreach ($properties as $name => $property) {
        if (!is_string($name) || !is_array($property)) {
            continue;
        }

        $fields[] = sprintf('%s%s: %s', $name, isset($required[$name]) ? '' : '?', recipeSchemaType($property));
    }

    return 'array{' . implode(', ', $fields) . '}';
}

$commit = trim((string) file_get_contents($root . '/schema/recipe.schema.commit'));
$aliases = [];
$rootProperties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];

foreach ($rootProperties as $name => $node) {
    if (!is_string($name) || !is_array($node)) {
        continue;
    }

    $type = $node['type'] ?? null;
    if ($type === 'object' || $type === 'array' || isset($node['additionalProperties'])) {
        $aliases[recipeTypeAlias($name)] = recipeSchemaType($node);
    }
}

$defs = is_array($schema['$defs'] ?? null) ? $schema['$defs'] : [];
foreach ($defs as $name => $node) {
    if (is_string($name) && is_array($node)) {
        $aliases[recipeTypeAlias($name)] = recipeSchemaType($node);
    }
}

$rootRequired = array_flip(is_array($schema['required'] ?? null) ? $schema['required'] : []);
$rootFields = [];
foreach ($rootProperties as $name => $node) {
    if (!is_string($name) || !is_array($node)) {
        continue;
    }

    $alias = recipeTypeAlias($name);
    $type = isset($aliases[$alias]) ? $alias : recipeSchemaType($node);
    $rootFields[] = sprintf('%s%s: %s', $name, isset($rootRequired[$name]) ? '' : '?', $type);
}

$lines = [
    '<?php',
    '',
    'declare(strict_types=1);',
    '',
    'namespace Siren\\Sdk\\Types;',
    '',
    '/**',
    ' * Generated from schema/recipe.schema.json. Do not edit this file by hand.',
    ' * Schema commit: ' . $commit,
    ' * Schema SHA256: ' . hash('sha256', $contents),
    ' *',
    ' * @phpstan-type Recipe array{' . implode(', ', $rootFields) . '}',
];

foreach ($aliases as $name => $type) {
    $lines[] = ' * @phpstan-type ' . $name . ' ' . $type;
}

$lines = array_merge($lines, [
    ' */',
    'final class RecipeTypes',
    '{',
    '    private function __construct()',
    '    {',
    '    }',
    '}',
    '',
]);

$output = implode("\n", $lines);

if ($check) {
    if (!is_file($target) || file_get_contents($target) !== $output) {
        fwrite(STDERR, "Generated recipe types are out of date. Run php scripts/generate-recipe-types.php.\n");
        exit(1);
    }

    exit(0);
}

if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0777, true) && !is_dir(dirname($target))) {
    throw new RuntimeException('Could not create the generated types directory.');
}

file_put_contents($target, $output);
fwrite(STDOUT, "Generated {$target}.\n");
