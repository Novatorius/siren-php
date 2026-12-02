<?php

declare(strict_types=1);

namespace Siren\Sdk\Resources;

use Siren\Sdk\HttpTransport;

/**
 * Runs temporary scenarios and reads the actions a Siren installation supports.
 *
 * @phpstan-import-type Recipe from \Siren\Sdk\Types\RecipeTypes
 * @phpstan-type ScenarioAction array{type: string, payload: array<string, mixed>, as?: string}
 * @phpstan-type Scenario array{recipe?: Recipe|null, actions: list<ScenarioAction>}
 */
final class Simulations extends ListResource
{
    public function __construct(HttpTransport $transport)
    {
        parent::__construct($transport, '/simulations');
    }

    /**
     * Runs a scenario and keeps none of its writes. Omit `recipe` to use the
     * current organization's configuration.
     *
     * Invalid scenarios raise BadRequestException. A busy or interrupted run
     * raises ConflictException. A plan-gated request raises PermissionException.
     *
     * @param Scenario $scenario
     *
     * @return array<int|string, mixed>
     */
    public function run(array $scenario): array
    {
        return $this->write('POST', $this->path . '/scenario', $scenario);
    }

    /** @return array<int|string, mixed> The supported action types and their live payload schemas. */
    public function actions(): array
    {
        return $this->read($this->path . '/actions');
    }
}
