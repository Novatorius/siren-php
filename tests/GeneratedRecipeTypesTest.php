<?php

declare(strict_types=1);

namespace Siren\Sdk\Tests;

final class GeneratedRecipeTypesTest extends TestCase
{
    public function testGeneratedRecipeTypesMatchTheCopiedSchema(): void
    {
        $schema = file_get_contents(dirname(__DIR__) . '/schema/recipe.schema.json');
        $types = file_get_contents(dirname(__DIR__) . '/src/Types/RecipeTypes.php');

        $this->assertIsString($schema);
        $this->assertIsString($types);
        $this->assertStringContainsString('Schema SHA256: ' . hash('sha256', $schema), $types);
    }
}
