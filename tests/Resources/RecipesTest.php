<?php

declare(strict_types=1);

namespace Siren\Sdk\Tests\Resources;

use Siren\Sdk\Exception\BadRequestException;
use Siren\Sdk\Exception\ConflictException;
use Siren\Sdk\Exception\NotFoundException;
use Siren\Sdk\Tests\TestCase;

final class RecipesTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function recipe(): array
    {
        return ['version' => 1, 'name' => 'Partner program', 'description' => 'A test recipe.'];
    }

    public function testCheckPostsTheRecipeAndOptions(): void
    {
        $siren = $this->hostSiren([self::hostJson(200, ['success' => true, 'preview' => []])]);

        $preview = $siren->recipes->check(self::recipe(), ['configurationOnly' => true]);

        $this->assertSame(['success' => true, 'preview' => []], $preview);
        $this->assertSame(['POST', '/siren/v1/recipes/preview'], [$this->sent()->getMethod(), $this->sentPath()]);
        $this->assertSame(self::recipe() + ['configurationOnly' => true], $this->sentJson());
    }

    public function testApplyPostsTheImportKeyAndIsNotRetried(): void
    {
        $siren = $this->hostSiren([
            self::hostJson(202, ['success' => true, 'jobId' => 'recipe1', 'status' => 'queued']),
        ]);

        $job = $siren->recipes->apply(self::recipe(), ['importKey' => 'migration:42', 'paused' => true]);

        $this->assertSame('recipe1', $job['jobId']);
        $this->assertSame(['POST', '/siren/v1/recipes/apply'], [$this->sent()->getMethod(), $this->sentPath()]);
        $this->assertSame(self::recipe() + ['importKey' => 'migration:42', 'paused' => true], $this->sentJson());
        $this->assertCount(1, $this->http->requests);
    }

    public function testReadMethodsSendTheirRoutesAndFilters(): void
    {
        $siren = $this->hostSiren([
            self::hostJson(200, ['success' => true, 'recipe' => self::recipe()]),
            self::hostJson(200, ['success' => true, 'recipes' => []]),
            self::hostJson(200, ['version' => 1]),
            self::hostJson(200, ['parts' => []]),
            self::hostJson(200, ['success' => true, 'items' => []]),
            self::hostJson(200, ['success' => true, 'jobId' => 'recipe1']),
        ]);

        $siren->recipes->export(['include' => ['programs', 'collaborators'], 'asCopy' => true]);
        $this->assertSame(['GET', '/siren/v1/recipes/export'], [$this->sent()->getMethod(), $this->sentPath()]);
        $this->assertSame(['include' => 'programs,collaborators', 'asCopy' => 'true'], $this->sentQuery());

        $siren->recipes->catalog(['goal' => 'affiliate', 'limit' => 10]);
        $this->assertSame(['GET', '/siren/v1/recipes/catalog'], [$this->sent()->getMethod(), $this->sentPath()]);
        $this->assertSame(['goal' => 'affiliate', 'limit' => '10'], $this->sentQuery());

        $siren->recipes->fetch('signed.catalog.token');
        $this->assertSame(['POST', '/siren/v1/recipes/fetch'], [$this->sent()->getMethod(), $this->sentPath()]);
        $this->assertSame(['token' => 'signed.catalog.token'], $this->sentJson());

        $siren->recipes->schema('programs');
        $this->assertSame(['GET', '/siren/v1/recipes/schema'], [$this->sent()->getMethod(), $this->sentPath()]);
        $this->assertSame(['part' => 'programs'], $this->sentQuery());

        $siren->recipes->listImports(['limit' => 10]);
        $this->assertSame(['GET', '/siren/v1/recipes/imports'], [$this->sent()->getMethod(), $this->sentPath()]);
        $this->assertSame(['limit' => '10'], $this->sentQuery());

        $siren->recipes->getImport('recipe1');
        $this->assertSame(['GET', '/siren/v1/recipes/imports/recipe1'], [$this->sent()->getMethod(), $this->sentPath()]);
    }

    public function testRecipeErrorsUseTheExistingExceptionTypes(): void
    {
        $siren = $this->hostSiren([
            self::hostJson(400, ['error' => ['message' => 'A recipe must have a name.', 'context' => []]]),
            self::hostJson(409, ['error' => ['message' => 'This recipe has already been applied.', 'context' => ['type' => 'RECIPE_ALREADY_APPLIED']]]),
            self::hostJson(404, ['error' => 'Recipe import job not found.']),
        ], ['maxRetries' => 0]);

        try {
            $siren->recipes->check(['version' => 1]);
            $this->fail('Expected a BadRequestException.');
        } catch (BadRequestException $e) {
            $this->assertSame(400, $e->getStatusCode());
        }

        try {
            $siren->recipes->apply(self::recipe(), ['importKey' => 'already-applied']);
            $this->fail('Expected a ConflictException.');
        } catch (ConflictException $e) {
            $this->assertSame('RECIPE_ALREADY_APPLIED', $e->getErrorCode());
        }

        $this->expectException(NotFoundException::class);
        $siren->recipes->getImport('gone');
    }
}
