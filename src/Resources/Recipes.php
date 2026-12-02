<?php

declare(strict_types=1);

namespace Siren\Sdk\Resources;

use Siren\Sdk\HttpTransport;

/**
 * Recipes (`/recipes`): validate, apply, export, and inspect Siren setup.
 *
 * @phpstan-import-type Recipe from \Siren\Sdk\Types\RecipeTypes
 */
final class Recipes extends ListResource
{
    public function __construct(HttpTransport $transport)
    {
        parent::__construct($transport, '/recipes');
    }

    /**
     * Checks a recipe without changing the organization. This is the recipe
     * dry run. The returned preview describes what an apply would create.
     *
     * @param Recipe                $recipe
     * @param array<string, mixed>  $options `configurationOnly`, `paused`, `source`, or `variableAnswers`.
     *
     * @return array<int|string, mixed>
     */
    public function check(array $recipe, array $options = []): array
    {
        return $this->write('POST', $this->path . '/preview', $recipe + $options);
    }

    /**
     * Applies a recipe and returns its import job. Set `importKey` in
     * `$options` to make an apply idempotent per organization. There is no
     * apply dry-run flag. Use check() before applying when a dry run is needed.
     *
     * @param Recipe                $recipe
     * @param array<string, mixed>  $options `configurationOnly`, `paused`, `importKey`, `source`, or `variableAnswers`.
     *
     * @return array<int|string, mixed>
     */
    public function apply(array $recipe, array $options = []): array
    {
        return $this->write('POST', $this->path . '/apply', $recipe + $options);
    }

    /**
     * Exports the current organization as a recipe.
     *
     * @param array<string, mixed> $params `include`, `sizes`, `ids`, and `asCopy` are supported.
     *
     * @return array<int|string, mixed>
     */
    public function export(array $params = []): array
    {
        return $this->read($this->path . '/export', $params);
    }

    /**
     * Lists the catalog recipes that fit this organization.
     *
     * @param array<string, mixed> $params `type`, `goal`, `requiredFeatures`, `integrations`, `tier`, `q`, and `limit` are supported.
     *
     * @return array<int|string, mixed>
     */
    public function catalog(array $params = []): array
    {
        return $this->read($this->path . '/catalog', $params);
    }

    /**
     * Fetches one catalog recipe from its signed catalog token.
     *
     * @return array<int|string, mixed>
     */
    public function fetch(string $token): array
    {
        if ($token === '') {
            throw new \InvalidArgumentException('A recipe catalog token is required.');
        }

        return $this->write('POST', $this->path . '/fetch', ['token' => $token]);
    }

    /**
     * Reads the recipe schema guide. Pass a stanza name such as `programs` to
     * include that stanza's fields in full.
     *
     * @return array<int|string, mixed>
     */
    public function schema(?string $part = null): array
    {
        return $this->read($this->path . '/schema', $part === null ? [] : ['part' => $part]);
    }

    /**
     * Lists recent recipe import jobs.
     *
     * @param array{limit?: int} $params
     *
     * @return array<int|string, mixed>
     */
    public function listImports(array $params = []): array
    {
        return $this->read($this->path . '/imports', $params);
    }

    /**
     * Gets one recipe import job. Call this again to poll its progress.
     *
     * @return array<int|string, mixed>
     */
    public function getImport(string $jobId): array
    {
        if ($jobId === '') {
            throw new \InvalidArgumentException('A recipe import job id is required.');
        }

        return $this->read($this->path . '/imports/' . rawurlencode($jobId));
    }
}
