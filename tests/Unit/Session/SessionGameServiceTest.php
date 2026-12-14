<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Tests\Unit\Session;

use Doctrine\DBAL\Connection;
use FamilyGamesPlugin\Core\Content\Game\GameEntity;
use FamilyGamesPlugin\Core\Content\Player\PlayerCollection;
use FamilyGamesPlugin\Core\Content\Player\PlayerEntity;
use FamilyGamesPlugin\Core\Content\Session\SessionEntity;
use FamilyGamesPlugin\Core\Content\SessionGame\SessionGameCollection;
use FamilyGamesPlugin\Core\Content\SessionGame\SessionGameEntity;
use FamilyGamesPlugin\Scoring\PlacementNormalizer;
use FamilyGamesPlugin\Scoring\ResultCalculator;
use FamilyGamesPlugin\Session\FamilyGamesException;
use FamilyGamesPlugin\Session\SessionGameService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\Uuid\Uuid;

class SessionGameServiceTest extends TestCase
{
    protected const SESSION = '0190a0b0c0d0e0f00000000000000001';
    protected const OTHER_SESSION = '0190a0b0c0d0e0f00000000000000002';
    protected const SESSION_GAME = '0190a0b0c0d0e0f00000000000000003';
    protected const ANNA = '0190a0b0c0d0e0f000000000000000a1';
    protected const BEN = '0190a0b0c0d0e0f000000000000000b2';
    protected const CARL = '0190a0b0c0d0e0f000000000000000c3';
    protected const STRANGER = '0190a0b0c0d0e0f000000000000000d4';

    /** @var list<string> */
    protected array $log = [];
    /** @var list<array{string, array<string, mixed>}> */
    protected array $queries = [];
    /** @var array{session_id: string, status: string}|false */
    protected array|false $lockedRow = false;
    /** @var list<string> */
    protected array $existingResultIds = [];
    /** @var list<string> participant ids returned by the current (locking) read */
    protected array $currentParticipantIds = [];
    /** @var list<array<int, array<string, mixed>>> */
    protected array $created = [];
    /** @var list<array<int, array<string, mixed>>> */
    protected array $deleted = [];
    /** @var list<array<int, array<string, mixed>>> */
    protected array $updated = [];
    /** @var list<Context> */
    protected array $writeContexts = [];
    protected ?Criteria $loadCriteria = null;
    protected ?SessionGameEntity $sessionGame = null;
    protected Context $context;

    protected function setUp(): void
    {
        $this->context = Context::createDefaultContext();
    }

    public function testSaveCreatesResultsAndSetsPlayed(): void
    {
        $this->givenSessionGame('running', [self::ANNA, self::BEN, self::CARL], [7, 6, 5, 4]);

        $this->service()->saveResult(self::SESSION, self::SESSION_GAME, [self::BEN => 2, self::ANNA => 1], $this->context);

        self::assertSame([[
            ['id' => $this->created[0][0]['id'], 'sessionGameId' => self::SESSION_GAME, 'playerId' => self::ANNA, 'place' => 1, 'points' => 7],
            ['id' => $this->created[0][1]['id'], 'sessionGameId' => self::SESSION_GAME, 'playerId' => self::BEN, 'place' => 2, 'points' => 6],
        ]], $this->created);
        foreach ($this->created[0] as $row) {
            self::assertTrue(Uuid::isValid((string) $row['id']));
        }
        self::assertSame([[['id' => self::SESSION_GAME, 'status' => 'played']]], $this->updated);
        self::assertSame([], $this->deleted);
        self::assertSame(['begin', 'lock', 'resultIds', 'participants', 'load', 'create', 'update', 'commit'], $this->log);
        foreach ($this->writeContexts as $writeContext) {
            self::assertSame($this->context, $writeContext);
        }
        self::assertCount(2, $this->writeContexts);
        $this->assertLockQueryIsParameterized();
        $this->assertLoadCriteria();
    }

    public function testSaveTwiceReplacesRows(): void
    {
        $this->givenSessionGame('planned', [self::ANNA, self::BEN], [7, 6]);
        $service = $this->service();
        $service->saveResult(self::SESSION, self::SESSION_GAME, [self::ANNA => 1, self::BEN => 2], $this->context);

        $firstIds = array_map(static fn (array $row): string => (string) $row['id'], $this->created[0]);
        $this->existingResultIds = $firstIds;
        $this->lockedRow = ['session_id' => self::SESSION, 'status' => 'played'];
        $this->log = [];
        $service->saveResult(self::SESSION, self::SESSION_GAME, [self::ANNA => 2, self::BEN => 1], $this->context);

        self::assertSame(['begin', 'lock', 'resultIds', 'participants', 'load', 'delete', 'create', 'commit'], $this->log);
        self::assertSame([array_map(static fn (string $id): array => ['id' => $id], $firstIds)], $this->deleted);
        self::assertSame([self::BEN, 1, 7], [$this->created[1][0]['playerId'], $this->created[1][0]['place'], $this->created[1][0]['points']]);
        self::assertSame([self::ANNA, 2, 6], [$this->created[1][1]['playerId'], $this->created[1][1]['place'], $this->created[1][1]['points']]);
        self::assertSame([], array_intersect($firstIds, array_column($this->created[1], 'id')));
        self::assertSame([[['id' => self::SESSION_GAME, 'status' => 'played']]], $this->updated, 'played stays played');
    }

    public function testEmptySaveOnPlayedGameDeletesAndSetsPlanned(): void
    {
        $this->givenSessionGame('played', [self::ANNA, self::BEN], [7, 6]);
        $this->existingResultIds = [Uuid::randomHex(), Uuid::randomHex()];

        $this->service()->saveResult(self::SESSION, self::SESSION_GAME, [], $this->context);

        self::assertSame([array_map(static fn (string $id): array => ['id' => $id], $this->existingResultIds)], $this->deleted);
        self::assertSame([], $this->created);
        self::assertSame([[['id' => self::SESSION_GAME, 'status' => 'planned']]], $this->updated);
        self::assertSame(['begin', 'lock', 'resultIds', 'participants', 'load', 'delete', 'update', 'commit'], $this->log);
    }

    public function testEmptySaveOnRunningGameStaysRunning(): void
    {
        $this->givenSessionGame('running', [self::ANNA, self::BEN], [7, 6]);

        $this->service()->saveResult(self::SESSION, self::SESSION_GAME, [], $this->context);

        self::assertSame([], $this->deleted);
        self::assertSame([], $this->created);
        self::assertSame([], $this->updated);
    }

    public function testSaveUsesStoredSchemeSnapshotAndTies(): void
    {
        $this->givenSessionGame('planned', [self::ANNA, self::BEN, self::CARL], [10, 5]);

        $this->service()->saveResult(self::SESSION, self::SESSION_GAME, [self::ANNA => 1, self::BEN => 1, self::CARL => 2], $this->context);

        self::assertSame(
            [[self::ANNA, 1, 10], [self::BEN, 1, 10], [self::CARL, 3, 0]],
            array_map(static fn (array $row): array => [$row['playerId'], $row['place'], $row['points']], $this->created[0]),
        );
    }

    public function testSaveRejectsSessionGameOfOtherSession(): void
    {
        $this->givenSessionGame('planned', [self::ANNA], [7], self::OTHER_SESSION);

        $this->assertRejected(FamilyGamesException::NOT_FOUND, fn () => $this->service()->saveResult(
            self::SESSION, self::SESSION_GAME, [self::ANNA => 1], $this->context,
        ));
        self::assertSame(['begin', 'lock'], $this->log);
    }

    public function testSaveRejectsMissingSessionGame(): void
    {
        $this->assertRejected(FamilyGamesException::NOT_FOUND, fn () => $this->service()->saveResult(
            self::SESSION, self::SESSION_GAME, [self::ANNA => 1], $this->context,
        ));
        self::assertSame(['begin', 'lock'], $this->log);
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidIds(): iterable
    {
        yield 'session not a uuid' => ['not-a-uuid', self::SESSION_GAME];
        yield 'session game not a uuid' => [self::SESSION, 'x' . substr(self::SESSION_GAME, 1)];
        yield 'session game too short' => [self::SESSION, substr(self::SESSION_GAME, 0, 30)];
        yield 'empty session game' => [self::SESSION, ''];
    }

    #[DataProvider('invalidIds')]
    public function testSaveRejectsInvalidIdsWithoutQuery(string $sessionId, string $sessionGameId): void
    {
        $this->givenSessionGame('planned', [self::ANNA], [7]);

        $this->assertRejected(FamilyGamesException::NOT_FOUND, fn () => $this->service()->saveResult(
            $sessionId, $sessionGameId, [self::ANNA => 1], $this->context,
        ));
        self::assertSame([], $this->queries);
    }

    public function testSaveAcceptsUppercaseIds(): void
    {
        $this->givenSessionGame('planned', [self::ANNA], [7]);

        $this->service()->saveResult(strtoupper(self::SESSION), strtoupper(self::SESSION_GAME), [self::ANNA => 1], $this->context);

        self::assertSame(self::SESSION_GAME, $this->created[0][0]['sessionGameId']);
        self::assertSame(['id' => Uuid::fromHexToBytes(self::SESSION_GAME)], $this->queries[0][1]);
    }

    public function testSaveRejectsNonParticipant(): void
    {
        $this->givenSessionGame('planned', [self::ANNA, self::BEN], [7, 6]);
        $this->existingResultIds = [Uuid::randomHex()];

        $this->assertRejected(FamilyGamesException::NOT_PARTICIPANT, fn () => $this->service()->saveResult(
            self::SESSION, self::SESSION_GAME, [self::ANNA => 1, self::STRANGER => 2], $this->context,
        ));
    }

    public function testSaveRejectsPlaceAboveParticipantCount(): void
    {
        $this->givenSessionGame('planned', [self::ANNA, self::BEN, self::CARL], [7, 6, 5, 4]);

        $this->assertRejected(FamilyGamesException::INVALID_PLACE, fn () => $this->service()->saveResult(
            self::SESSION, self::SESSION_GAME, [self::ANNA => 1, self::BEN => 4], $this->context,
        ));
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidPlaces(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1];
        yield 'numeric string' => ['1'];
        yield 'float' => [1.0];
        yield 'null' => [null];
        yield 'bool' => [true];
    }

    #[DataProvider('invalidPlaces')]
    public function testSaveRejectsNonPositiveOrNonIntegerPlaces(mixed $place): void
    {
        $this->givenSessionGame('planned', [self::ANNA, self::BEN], [7, 6]);
        /** @var array<string, int> $places deliberately wrong at runtime */
        $places = [self::ANNA => 1, self::BEN => $place];

        $this->assertRejected(FamilyGamesException::INVALID_PLACE, fn () => $this->service()->saveResult(
            self::SESSION, self::SESSION_GAME, $places, $this->context,
        ));
    }

    public function testInactiveParticipantCanReceiveResult(): void
    {
        $this->givenSessionGame('planned', [self::ANNA, self::BEN], [7, 6], inactive: [self::BEN]);

        $this->service()->saveResult(self::SESSION, self::SESSION_GAME, [self::BEN => 1], $this->context);

        self::assertSame([[self::BEN, 1, 7]], array_map(
            static fn (array $row): array => [$row['playerId'], $row['place'], $row['points']],
            $this->created[0],
        ));
        self::assertSame([[['id' => self::SESSION_GAME, 'status' => 'played']]], $this->updated);
    }

    public function testMarkRunningSetsRunningUnderLock(): void
    {
        $this->givenSessionGame('planned', [self::ANNA]);

        $this->service()->markRunning(self::SESSION, self::SESSION_GAME, $this->context);

        self::assertSame([[['id' => self::SESSION_GAME, 'status' => 'running']]], $this->updated);
        self::assertSame(['begin', 'lock', 'update', 'commit'], $this->log);
        self::assertStringContainsString('FOR UPDATE', $this->queries[0][0]);
        self::assertSame([$this->context], $this->writeContexts);
    }

    public function testUnmarkRunningSetsPlanned(): void
    {
        $this->givenSessionGame('running', [self::ANNA]);

        $this->service()->unmarkRunning(self::SESSION, self::SESSION_GAME, $this->context);

        self::assertSame([[['id' => self::SESSION_GAME, 'status' => 'planned']]], $this->updated);
        self::assertSame(['begin', 'lock', 'update', 'commit'], $this->log);
    }

    /** @return iterable<string, array{string, string}> */
    public static function forbiddenTransitions(): iterable
    {
        yield 'start played' => ['markRunning', 'played'];
        yield 'start running' => ['markRunning', 'running'];
        yield 'stop planned' => ['unmarkRunning', 'planned'];
        yield 'stop played' => ['unmarkRunning', 'played'];
    }

    #[DataProvider('forbiddenTransitions')]
    public function testForbiddenTransitionsThrow(string $method, string $status): void
    {
        $this->givenSessionGame($status, [self::ANNA]);
        $service = $this->service();

        $this->assertRejected(FamilyGamesException::TRANSITION_NOT_ALLOWED, fn () => $service->{$method}(
            self::SESSION, self::SESSION_GAME, $this->context,
        ));
    }

    public function testMarkRunningOnPlayedGameThrows(): void
    {
        $this->givenSessionGame('played', [self::ANNA]);

        $this->assertRejected(FamilyGamesException::TRANSITION_NOT_ALLOWED, fn () => $this->service()->markRunning(
            self::SESSION, self::SESSION_GAME, $this->context,
        ));
    }

    public function testRunningTransitionsCheckOwnershipAndIds(): void
    {
        $this->givenSessionGame('planned', [self::ANNA], sessionId: self::OTHER_SESSION);
        $this->assertRejected(FamilyGamesException::NOT_FOUND, fn () => $this->service()->markRunning(
            self::SESSION, self::SESSION_GAME, $this->context,
        ));
        $this->assertRejected(FamilyGamesException::NOT_FOUND, fn () => $this->service()->unmarkRunning(
            self::SESSION, 'invalid', $this->context,
        ));
    }

    protected function assertRejected(string $errorCode, \Closure $call): void
    {
        try {
            $call();
            self::fail('Expected FamilyGamesException ' . $errorCode);
        } catch (FamilyGamesException $exception) {
            self::assertSame($errorCode, $exception->getErrorCode());
        }
        self::assertSame([], $this->created, 'nothing created');
        self::assertSame([], $this->deleted, 'nothing deleted');
        self::assertSame([], $this->updated, 'nothing updated');
        self::assertNotContains('commit', $this->log);
    }

    public function testParticipantRemovedSinceDalSnapshotIsRejectedByCurrentRead(): void
    {
        $this->givenSessionGame('planned', [self::ANNA, self::BEN], [7, 6]);
        $this->currentParticipantIds = [self::ANNA];
        $this->existingResultIds = [Uuid::randomHex()];

        $this->assertRejected(FamilyGamesException::NOT_PARTICIPANT, fn () => $this->service()->saveResult(
            self::SESSION, self::SESSION_GAME, [self::BEN => 1], $this->context,
        ));
    }

    public function testPlaceLimitUsesCurrentParticipantCount(): void
    {
        $this->givenSessionGame('planned', [self::ANNA, self::BEN, self::CARL], [7, 6, 5]);
        $this->currentParticipantIds = [self::ANNA, self::BEN];

        $this->assertRejected(FamilyGamesException::INVALID_PLACE, fn () => $this->service()->saveResult(
            self::SESSION, self::SESSION_GAME, [self::ANNA => 3], $this->context,
        ));
    }

    public function testParticipantAddedSinceDalSnapshotIsAcceptedByCurrentRead(): void
    {
        $this->givenSessionGame('planned', [self::ANNA], [7, 6]);
        $this->currentParticipantIds = [self::ANNA, self::BEN];

        $this->service()->saveResult(self::SESSION, self::SESSION_GAME, [self::ANNA => 2, self::BEN => 1], $this->context);

        self::assertSame([[self::BEN, 1, 7], [self::ANNA, 2, 6]], array_map(
            static fn (array $row): array => [$row['playerId'], $row['place'], $row['points']],
            $this->created[0],
        ));
        self::assertSame([$this->context, $this->context], $this->writeContexts);
    }

    protected function assertLockQueryIsParameterized(): void
    {
        [$participantSql, $participantParams] = $this->queries[2];
        self::assertStringContainsString('mucki_fg_session_player', $participantSql);
        self::assertStringContainsString('FOR SHARE', $participantSql);
        self::assertSame(['id' => Uuid::fromHexToBytes(self::SESSION)], $participantParams);
        [$sql, $params] = $this->queries[0];
        self::assertStringContainsString('FOR UPDATE', $sql);
        self::assertStringContainsString('mucki_fg_session_game', $sql);
        self::assertSame(['id' => Uuid::fromHexToBytes(self::SESSION_GAME)], $params);
        [$resultSql, $resultParams] = $this->queries[1];
        self::assertStringContainsString('mucki_fg_result', $resultSql);
        self::assertStringContainsString('FOR UPDATE', $resultSql);
        self::assertSame(['id' => Uuid::fromHexToBytes(self::SESSION_GAME)], $resultParams);
    }

    protected function assertLoadCriteria(): void
    {
        self::assertNotNull($this->loadCriteria);
        self::assertSame([self::SESSION_GAME], $this->loadCriteria->getIds());
        self::assertTrue($this->loadCriteria->hasAssociation('session'));
        self::assertTrue($this->loadCriteria->getAssociation('session')->hasAssociation('players'));
        self::assertTrue($this->loadCriteria->hasAssociation('game'));
    }

    /**
     * @param list<string> $participantIds
     * @param list<int> $schemePoints
     * @param list<string> $inactive
     */
    protected function givenSessionGame(
        string $status,
        array $participantIds,
        array $schemePoints = [],
        string $sessionId = self::SESSION,
        array $inactive = [],
    ): void {
        $this->lockedRow = ['session_id' => $sessionId, 'status' => $status];
        $this->currentParticipantIds = $participantIds;
        $players = new PlayerCollection();
        foreach ($participantIds as $playerId) {
            $player = new PlayerEntity();
            $player->setId($playerId);
            $player->setFirstName('P' . substr($playerId, -2));
            $player->setLastName('Test');
            $player->setActive(!in_array($playerId, $inactive, true));
            $players->add($player);
        }
        $session = new SessionEntity();
        $session->setId($sessionId);
        $session->setPlayers($players);
        $game = new GameEntity();
        $game->setId('0190a0b0c0d0e0f000000000000000ff');
        $game->setPointsScheme(array_map(
            static fn (int $points, int $index): array => ['place' => $index + 1, 'points' => $points],
            $schemePoints,
            array_keys($schemePoints),
        ));
        $sessionGame = new SessionGameEntity();
        $sessionGame->setId(self::SESSION_GAME);
        $sessionGame->setSessionId($sessionId);
        $sessionGame->setGameId($game->getId());
        $sessionGame->setStatus($status);
        $sessionGame->setPosition(1);
        $sessionGame->setSession($session);
        $sessionGame->setGame($game);
        $this->sessionGame = $sessionGame;
    }

    protected function service(): SessionGameService
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('transactional')->willReturnCallback(function (\Closure $callback) use ($connection): mixed {
            $this->log[] = 'begin';
            $result = $callback($connection);
            $this->log[] = 'commit';

            return $result;
        });
        $connection->method('fetchAssociative')->willReturnCallback(function (string $sql, array $params): array|false {
            $this->log[] = 'lock';
            $this->queries[] = [$sql, $params];

            return $this->lockedRow === false ? false : [
                'session_id' => $this->lockedRow['session_id'],
                'status' => $this->lockedRow['status'],
            ];
        });
        $connection->method('fetchFirstColumn')->willReturnCallback(function (string $sql, array $params): array {
            $this->queries[] = [$sql, $params];
            if (str_contains($sql, 'mucki_fg_session_player')) {
                $this->log[] = 'participants';

                return $this->currentParticipantIds;
            }
            $this->log[] = 'resultIds';

            return $this->existingResultIds;
        });

        return new SessionGameService(
            $connection,
            $this->sessionGameRepository(),
            $this->resultRepository(),
            new ResultCalculator(new PlacementNormalizer()),
        );
    }

    protected function sessionGameRepository(): EntityRepository
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('search')->willReturnCallback(function (Criteria $criteria, Context $context): EntitySearchResult {
            $this->log[] = 'load';
            $this->loadCriteria = $criteria;
            $collection = new SessionGameCollection($this->sessionGame === null ? [] : [$this->sessionGame]);

            return new EntitySearchResult(
                $this->sessionGame?->getApiAlias() ?? 'mucki_fg_session_game',
                $collection->count(), $collection, null, $criteria, $context,
            );
        });
        $repository->method('update')->willReturnCallback(function (array $data, Context $context): EntityWrittenContainerEvent {
            $this->log[] = 'update';
            $this->updated[] = $data;
            $this->writeContexts[] = $context;

            return EntityWrittenContainerEvent::createWithWrittenEvents([], $context, []);
        });

        return $repository;
    }

    protected function resultRepository(): EntityRepository
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('create')->willReturnCallback(function (array $data, Context $context): EntityWrittenContainerEvent {
            $this->log[] = 'create';
            $this->created[] = $data;
            $this->writeContexts[] = $context;

            return EntityWrittenContainerEvent::createWithWrittenEvents([], $context, []);
        });
        $repository->method('delete')->willReturnCallback(function (array $data, Context $context): EntityWrittenContainerEvent {
            $this->log[] = 'delete';
            $this->deleted[] = $data;
            $this->writeContexts[] = $context;

            return EntityWrittenContainerEvent::createWithWrittenEvents([], $context, []);
        });

        return $repository;
    }
}
