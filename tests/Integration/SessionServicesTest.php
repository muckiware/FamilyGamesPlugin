<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Tests\Integration;

use Doctrine\DBAL\Connection;
use FamilyGamesPlugin\Scoring\PlacementNormalizer;
use FamilyGamesPlugin\Scoring\ResultCalculator;
use FamilyGamesPlugin\Session\FamilyGamesException;
use FamilyGamesPlugin\Session\ParticipantService;
use FamilyGamesPlugin\Session\ResultLookup;
use FamilyGamesPlugin\Session\SessionGameService;
use FamilyGamesPlugin\Standings\StandingRow;
use FamilyGamesPlugin\Standings\StandingsRanker;
use FamilyGamesPlugin\Standings\StandingsReader;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\Framework\DataAbstractionLayer\Write\WriteException;
use Shopware\Core\Framework\Plugin\KernelPluginLoader\DbalKernelPluginLoader;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Kernel;

/** Services, write guard and standings against the real database; every fixture write is rolled back. */
class SessionServicesTest extends TestCase
{
    protected static Kernel $kernel;
    protected Connection $connection;
    protected Context $context;
    /** @var array<string, string> */
    protected array $ids;

    public static function setUpBeforeClass(): void
    {
        $root = dirname(__DIR__, 5);
        $loader = require $root . '/vendor/autoload.php';
        self::$kernel = KernelFactory::create(
            environment: 'dev', debug: true, classLoader: $loader,
            pluginLoader: new DbalKernelPluginLoader($loader, null, Kernel::getConnection()),
        );
        self::$kernel->boot();
    }

    public static function tearDownAfterClass(): void { self::$kernel->shutdown(); }

    protected function setUp(): void
    {
        $this->connection = self::$kernel->getContainer()->get(Connection::class);
        $this->context = Context::createCLIContext();
        $this->connection->beginTransaction();
        $this->ids = [];
        foreach (['anna', 'ben', 'opa', 'ghost', 'newbie', 'game', 'session', 'otherSession', 'round', 'secondRound', 'otherRound'] as $name) {
            $this->ids[$name] = Uuid::randomHex();
        }
        $this->repository('player')->create([
            ['id' => $this->ids['anna'], 'firstName' => 'Anna', 'nickname' => 'Anni', 'lastName' => 'FG Integration'],
            ['id' => $this->ids['ben'], 'firstName' => 'Ben', 'lastName' => 'FG Integration'],
            ['id' => $this->ids['opa'], 'firstName' => 'Opa', 'lastName' => 'FG Integration'],
            ['id' => $this->ids['ghost'], 'firstName' => 'Ghost', 'lastName' => 'FG Integration', 'active' => false],
            ['id' => $this->ids['newbie'], 'firstName' => 'Newbie', 'lastName' => 'FG Integration'],
        ], $this->context);
        $this->repository('game')->create([['id' => $this->ids['game'], 'name' => 'FG Integration', 'pointsScheme' => [
            ['place' => 1, 'points' => 7], ['place' => 2, 'points' => 6], ['place' => 3, 'points' => 5],
        ]]], $this->context);
        $this->repository('session')->create([
            [
                'id' => $this->ids['session'], 'startDate' => '2026-12-14',
                'players' => [['id' => $this->ids['anna']], ['id' => $this->ids['ben']], ['id' => $this->ids['opa']]],
                'sessionGames' => [
                    ['id' => $this->ids['round'], 'gameId' => $this->ids['game'], 'position' => 1],
                    ['id' => $this->ids['secondRound'], 'gameId' => $this->ids['game'], 'position' => 2],
                ],
            ],
            [
                'id' => $this->ids['otherSession'], 'startDate' => '2026-12-15',
                'players' => [['id' => $this->ids['anna']]],
                'sessionGames' => [['id' => $this->ids['otherRound'], 'gameId' => $this->ids['game'], 'position' => 1]],
            ],
        ], $this->context);
    }

    protected function tearDown(): void
    {
        while (isset($this->connection) && $this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
    }

    public function testSaveStoresPointsReplacesRowsAndClears(): void
    {
        $service = $this->sessionGameService();
        $service->saveResult($this->ids['session'], $this->ids['round'], [$this->ids['anna'] => 1, $this->ids['ben'] => 2], $this->context);
        self::assertSame([[$this->ids['anna'], 1, 7], [$this->ids['ben'], 2, 6]], $this->results('round'));
        self::assertSame('played', $this->gameStatus('round'));

        $service->saveResult($this->ids['session'], $this->ids['round'], [$this->ids['ben'] => 1, $this->ids['opa'] => 1, $this->ids['anna'] => 2], $this->context);
        self::assertSame([[$this->ids['ben'], 1, 7], [$this->ids['opa'], 1, 7], [$this->ids['anna'], 3, 5]], $this->sorted($this->results('round')));

        $service->saveResult($this->ids['session'], $this->ids['round'], [], $this->context);
        self::assertSame([], $this->results('round'));
        self::assertSame('planned', $this->gameStatus('round'));
    }

    public function testSavePointsAreSnapshotOfSchemeAtSaveTime(): void
    {
        $this->sessionGameService()->saveResult($this->ids['session'], $this->ids['round'], [$this->ids['anna'] => 1], $this->context);
        $this->repository('game')->update([['id' => $this->ids['game'], 'pointsScheme' => [['place' => 1, 'points' => 100]]]], $this->context);
        self::assertSame([[$this->ids['anna'], 1, 7]], $this->results('round'));
    }

    public function testInactiveParticipantCanReceiveResultAndRunningRules(): void
    {
        $this->repository('player')->update([['id' => $this->ids['opa'], 'active' => false]], $this->context);
        $service = $this->sessionGameService();
        $service->markRunning($this->ids['session'], $this->ids['round'], $this->context);
        self::assertSame('running', $this->gameStatus('round'));
        $service->saveResult($this->ids['session'], $this->ids['round'], [], $this->context);
        self::assertSame('running', $this->gameStatus('round'));

        $service->saveResult($this->ids['session'], $this->ids['round'], [$this->ids['opa'] => 1], $this->context);
        self::assertSame([[$this->ids['opa'], 1, 7]], $this->results('round'));
        $this->assertFamilyGamesError(FamilyGamesException::TRANSITION_NOT_ALLOWED, fn () => $service->markRunning($this->ids['session'], $this->ids['round'], $this->context));
        $this->assertFamilyGamesError(FamilyGamesException::TRANSITION_NOT_ALLOWED, fn () => $service->unmarkRunning($this->ids['session'], $this->ids['round'], $this->context));
    }

    public function testSaveRejectionsWriteNothing(): void
    {
        $service = $this->sessionGameService();
        $this->assertFamilyGamesError(FamilyGamesException::NOT_FOUND, fn () => $service->saveResult(
            $this->ids['session'], $this->ids['otherRound'], [$this->ids['anna'] => 1], $this->context,
        ));
        $this->assertFamilyGamesError(FamilyGamesException::NOT_FOUND, fn () => $service->saveResult(
            $this->ids['session'], Uuid::randomHex(), [$this->ids['anna'] => 1], $this->context,
        ));
        $this->assertFamilyGamesError(FamilyGamesException::NOT_PARTICIPANT, fn () => $service->saveResult(
            $this->ids['session'], $this->ids['round'], [$this->ids['anna'] => 1, $this->ids['newbie'] => 2], $this->context,
        ));
        $this->assertFamilyGamesError(FamilyGamesException::INVALID_PLACE, fn () => $service->saveResult(
            $this->ids['session'], $this->ids['round'], [$this->ids['anna'] => 4], $this->context,
        ));
        self::assertSame([], $this->results('round'));
        self::assertSame([], $this->results('otherRound'));
        self::assertSame('planned', $this->gameStatus('round'));
    }

    public function testParticipantsAddAndSelectable(): void
    {
        $service = new ParticipantService($this->connection, $this->repository('player'), $this->repository('session_player'));
        $selectable = $service->selectablePlayers($this->ids['session'], $this->context)->getIds();
        self::assertContains($this->ids['newbie'], $selectable);
        foreach (['anna', 'ben', 'opa', 'ghost'] as $excluded) {
            self::assertNotContains($this->ids[$excluded], $selectable, $excluded);
        }

        $service->addParticipant($this->ids['session'], $this->ids['newbie'], $this->context);
        self::assertSame(1, (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM mucki_fg_session_player WHERE session_id = :s AND player_id = :p',
            ['s' => Uuid::fromHexToBytes($this->ids['session']), 'p' => Uuid::fromHexToBytes($this->ids['newbie'])],
        ));
        $this->assertFamilyGamesError(FamilyGamesException::PLAYER_NOT_SELECTABLE, fn () => $service->addParticipant($this->ids['session'], $this->ids['newbie'], $this->context));
        $this->assertFamilyGamesError(FamilyGamesException::PLAYER_NOT_SELECTABLE, fn () => $service->addParticipant($this->ids['session'], $this->ids['ghost'], $this->context));
        $this->assertFamilyGamesError(FamilyGamesException::NOT_FOUND, fn () => $service->addParticipant(Uuid::randomHex(), $this->ids['ghost'], $this->context));
    }

    public function testResultLookupIsScopedToSession(): void
    {
        $lookup = new ResultLookup($this->connection);
        $this->sessionGameService()->saveResult($this->ids['otherSession'], $this->ids['otherRound'], [$this->ids['anna'] => 1], $this->context);

        self::assertTrue($lookup->hasResultsForParticipant($this->ids['otherSession'], $this->ids['anna']));
        self::assertFalse($lookup->hasResultsForParticipant($this->ids['session'], $this->ids['anna']));
        self::assertTrue($lookup->hasResultsForSessionGame($this->ids['otherRound']));
        self::assertFalse($lookup->hasResultsForSessionGame($this->ids['round']));
        self::assertSame($this->ids['session'], $lookup->findSessionIdOfSessionGame($this->ids['round']));
    }

    public function testGuardBlocksParticipantRemovalWithResultsAndAllowsWithout(): void
    {
        $this->sessionGameService()->saveResult($this->ids['session'], $this->ids['round'], [$this->ids['anna'] => 1], $this->context);
        $mapping = $this->repository('session_player');

        $this->assertGuardError('FAMILY_GAMES_HAS_RESULTS', fn () => $mapping->delete([['sessionId' => $this->ids['session'], 'playerId' => $this->ids['anna']]], $this->context));
        self::assertSame(3, $this->mappingCount('session'));

        $mapping->delete([['sessionId' => $this->ids['session'], 'playerId' => $this->ids['ben']]], $this->context);
        self::assertSame(2, $this->mappingCount('session'));
    }

    public function testSessionDeletionCascadesDespiteResultsAndPlayerWithoutResultsCanBeDeleted(): void
    {
        $this->sessionGameService()->saveResult($this->ids['session'], $this->ids['round'], [$this->ids['anna'] => 1, $this->ids['ben'] => 2], $this->context);
        $this->repository('player')->delete([['id' => $this->ids['opa']]], $this->context);
        self::assertSame(2, $this->mappingCount('session'));

        $this->repository('session')->delete([['id' => $this->ids['session']]], $this->context);
        self::assertSame(0, $this->repository('session_game')->searchIds(new Criteria([$this->ids['round'], $this->ids['secondRound']]), $this->context)->getTotal());
        self::assertSame([], $this->results('round'));
        self::assertSame(1, $this->repository('session')->searchIds(new Criteria([$this->ids['otherSession']]), $this->context)->getTotal());
    }

    public function testGuardValidatesPointsSchemeIncludingNestedWrites(): void
    {
        $invalid = [['place' => 1, 'points' => 7], ['place' => 3, 'points' => 5]];
        $this->assertGuardError('FAMILY_GAMES_INVALID_POINTS_SCHEME', fn () => $this->repository('game')->create([[
            'id' => Uuid::randomHex(), 'name' => 'FG Integration bad', 'pointsScheme' => $invalid,
        ]], $this->context));
        $this->assertGuardError('FAMILY_GAMES_INVALID_POINTS_SCHEME', fn () => $this->repository('game')->update([[
            'id' => $this->ids['game'], 'pointsScheme' => [['place' => 1, 'points' => -1]],
        ]], $this->context));
        $nestedGameId = Uuid::randomHex();
        $this->assertGuardError('FAMILY_GAMES_INVALID_POINTS_SCHEME', fn () => $this->repository('session_game')->create([[
            'sessionId' => $this->ids['session'], 'position' => 9,
            'game' => ['id' => $nestedGameId, 'name' => 'FG Integration nested', 'pointsScheme' => [['place' => 1, 'points' => '7']]],
        ]], $this->context));
        self::assertSame(0, $this->repository('game')->searchIds(new Criteria([$nestedGameId]), $this->context)->getTotal());

        $this->repository('game')->update([['id' => $this->ids['game'], 'pointsScheme' => []]], $this->context);
        self::assertSame([], $this->repository('game')->search(new Criteria([$this->ids['game']]), $this->context)->first()?->getPointsScheme());
    }

    public function testStandingsCountOnlyPlayedGamesAndHistorySemantics(): void
    {
        $service = $this->sessionGameService();
        $service->saveResult($this->ids['session'], $this->ids['round'], [$this->ids['anna'] => 1, $this->ids['ben'] => 2], $this->context);
        $service->saveResult($this->ids['session'], $this->ids['secondRound'], [$this->ids['ben'] => 1, $this->ids['opa'] => 2], $this->context);
        $service->saveResult($this->ids['otherSession'], $this->ids['otherRound'], [$this->ids['anna'] => 1], $this->context);
        // A result row on a non-played game must not count (e.g. status changed by the admin).
        $this->connection->update('mucki_fg_session_game', ['status' => 'running'], ['id' => Uuid::fromHexToBytes($this->ids['secondRound'])]);
        $this->repository('player')->update([['id' => $this->ids['opa'], 'active' => false]], $this->context);

        $reader = new StandingsReader($this->connection, $this->repository('player'), new StandingsRanker());
        self::assertSame([
            [$this->ids['anna'], 'Anni', 7, 1, 1],
            [$this->ids['ben'], 'Ben', 6, 1, 2],
            [$this->ids['opa'], 'Opa', 0, 0, 3],
        ], $this->standing($reader->forSession($this->ids['session'], $this->context)));

        $allTime = $this->standingsById($reader->allTime($this->context));
        self::assertSame(['Anni', 14, 2], [$allTime[$this->ids['anna']]->displayName, $allTime[$this->ids['anna']]->points, $allTime[$this->ids['anna']]->gamesPlayed]);
        self::assertSame([6, 1], [$allTime[$this->ids['ben']]->points, $allTime[$this->ids['ben']]->gamesPlayed]);
        self::assertSame([0, 0], [$allTime[$this->ids['opa']]->points, $allTime[$this->ids['opa']]->gamesPlayed], 'inactive with result history stays listed');
        self::assertSame([0, 0], [$allTime[$this->ids['newbie']]->points, $allTime[$this->ids['newbie']]->gamesPlayed], 'active without results listed');
        self::assertArrayNotHasKey($this->ids['ghost'], $allTime, 'inactive without results hidden');
    }

    protected function sessionGameService(): SessionGameService
    {
        return new SessionGameService(
            $this->connection, $this->repository('session_game'), $this->repository('result'),
            new ResultCalculator(new PlacementNormalizer()),
        );
    }

    protected function repository(string $entity): EntityRepository
    {
        return self::$kernel->getContainer()->get('mucki_fg_' . $entity . '.repository');
    }

    /** @return list<array{string, int, int}> */
    protected function results(string $round): array
    {
        $criteria = (new Criteria())->addFilter(new \Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter('sessionGameId', $this->ids[$round]));
        $criteria->addSorting(new FieldSorting('place'), new FieldSorting('playerId'));
        $rows = [];
        foreach ($this->repository('result')->search($criteria, $this->context)->getEntities() as $result) {
            $rows[] = [$result->getPlayerId(), $result->getPlace(), $result->getPoints()];
        }

        return $this->sorted($rows);
    }

    /**
     * @param list<array{string, int, int}> $rows
     * @return list<array{string, int, int}>
     */
    protected function sorted(array $rows): array
    {
        usort($rows, static fn (array $a, array $b): int => ($a[1] <=> $b[1]) ?: strcmp($a[0], $b[0]));

        return $rows;
    }

    protected function gameStatus(string $round): string
    {
        return (string) $this->repository('session_game')->search(new Criteria([$this->ids[$round]]), $this->context)->first()?->getStatus();
    }

    protected function mappingCount(string $session): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM mucki_fg_session_player WHERE session_id = :id',
            ['id' => Uuid::fromHexToBytes($this->ids[$session])],
        );
    }

    /**
     * @param list<StandingRow> $rows
     * @return list<array{string, string, int, int, int}>
     */
    protected function standing(array $rows): array
    {
        return array_map(static fn (StandingRow $row): array => [$row->playerId, $row->displayName, $row->points, $row->gamesPlayed, $row->rank], $rows);
    }

    /**
     * @param list<StandingRow> $rows
     * @return array<string, StandingRow>
     */
    protected function standingsById(array $rows): array
    {
        return array_column(array_map(static fn (StandingRow $row): array => ['id' => $row->playerId, 'row' => $row], $rows), 'row', 'id');
    }

    protected function assertFamilyGamesError(string $code, \Closure $call): void
    {
        try {
            $call();
            self::fail('Expected ' . $code);
        } catch (FamilyGamesException $exception) {
            self::assertSame($code, $exception->getErrorCode());
        }
    }

    protected function assertGuardError(string $code, \Closure $call): void
    {
        try {
            $call();
            self::fail('Expected write guard violation ' . $code);
        } catch (WriteException $exception) {
            self::assertContains($code, array_column(iterator_to_array($exception->getErrors(), false), 'code'));
        }
    }
}
