<?php

declare(strict_types=1);

namespace Siren\Sdk\Tests\Resources;

use Siren\Sdk\Exception\BadRequestException;
use Siren\Sdk\Exception\ConflictException;
use Siren\Sdk\Exception\PermissionException;
use Siren\Sdk\Tests\TestCase;

final class SimulationsTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function recipe(): array
    {
        return ['version' => 1, 'name' => 'Partner program', 'description' => 'A test recipe.'];
    }

    /** @return list<array<string, mixed>> */
    private static function actions(): array
    {
        return [['type' => 'sale_triggered', 'payload' => ['total' => 49.99], 'as' => 'first-sale']];
    }

    public function testRunPostsAScenarioWithAndWithoutARecipe(): void
    {
        $siren = $this->hostSiren([
            self::hostJson(200, ['simulated' => true, 'actions' => []]),
            self::hostJson(200, ['simulated' => true, 'actions' => []]),
        ]);

        $siren->simulations->run(['actions' => self::actions()]);
        $this->assertSame(['POST', '/siren/v1/simulations/scenario'], [$this->sent()->getMethod(), $this->sentPath()]);
        $this->assertSame(['actions' => self::actions()], $this->sentJson());

        $siren->simulations->run(['recipe' => self::recipe(), 'actions' => self::actions()]);
        $this->assertSame(['recipe' => self::recipe(), 'actions' => self::actions()], $this->sentJson());
    }

    public function testActionsReadsTheLiveActionCatalog(): void
    {
        $siren = $this->hostSiren([self::hostJson(200, ['actions' => [['type' => 'sale_triggered', 'schema' => []]]])]);

        $actions = $siren->simulations->actions();

        $this->assertSame('/siren/v1/simulations/actions', $this->sentPath());
        $this->assertSame('sale_triggered', $actions['actions'][0]['type']);
    }

    public function testEngineRefusalsUseTheExistingExceptionTypes(): void
    {
        $siren = $this->hostSiren([
            self::hostJson(400, ['error' => 'each action must have a string type.']),
            self::hostJson(409, ['error' => ['message' => 'Another simulation is running.', 'code' => 'simulation_busy']]),
            self::hostJson(403, ['error' => ['message' => 'This feature requires a higher plan.', 'code' => 'plan_required']]),
        ], ['maxRetries' => 0]);

        try {
            $siren->simulations->run(['actions' => []]);
            $this->fail('Expected a BadRequestException.');
        } catch (BadRequestException $e) {
            $this->assertSame(400, $e->getStatusCode());
        }

        try {
            $siren->simulations->run(['actions' => self::actions()]);
            $this->fail('Expected a ConflictException.');
        } catch (ConflictException $e) {
            $this->assertSame('simulation_busy', $e->getErrorCode());
        }

        $this->expectException(PermissionException::class);
        $siren->simulations->run(['actions' => self::actions()]);
    }
}
