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
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use FamilyGamesPlugin\Core\Content\Game\GameEntity;
use FamilyGamesPlugin\Core\Content\Session\SessionEntity;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Validation\RestrictDeleteViolationException;
use Shopware\Core\Framework\DataAbstractionLayer\Write\WriteException;
use Shopware\Core\Framework\Plugin\KernelPluginLoader\DbalKernelPluginLoader;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Kernel;
use PHPUnit\Framework\TestCase;

/** Runs only when explicitly selected; all fixture writes are rolled back. */
class SchemaTest extends TestCase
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

    protected function setUp(): void
    {
        $this->connection = self::$kernel->getContainer()->get(Connection::class);
        $this->context = Context::createCLIContext();
        $this->connection->beginTransaction();
        $this->ids = [];
        foreach (['player', 'otherPlayer', 'game', 'session', 'round', 'secondRound', 'result', 'media'] as $name) {
            $this->ids[$name] = Uuid::randomHex();
        }
        $this->repository('player')->create([
            ['id' => $this->ids['player'], 'firstName' => 'Anna', 'lastName' => 'Schema Test', 'birthday' => '2000-01-02'],
            ['id' => $this->ids['otherPlayer'], 'firstName' => 'Ben', 'lastName' => 'Schema Test'],
        ], $this->context);
        $this->repository('game')->create([['id' => $this->ids['game'], 'name' => 'Schema Test']], $this->context);
        $this->repository('session')->create([[
            'id' => $this->ids['session'], 'startDate' => '2026-12-14',
            'players' => [['id' => $this->ids['player']], ['id' => $this->ids['otherPlayer']]],
            'sessionGames' => [
                ['id' => $this->ids['round'], 'gameId' => $this->ids['game'], 'position' => 1],
                ['id' => $this->ids['secondRound'], 'gameId' => $this->ids['game'], 'position' => 2],
            ],
        ]], $this->context);
    }

    protected function tearDown(): void
    {
        while (isset($this->connection) && $this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
    }

    public static function tearDownAfterClass(): void { self::$kernel->shutdown(); }

    public function testRepositoriesDefaultsAndAssociations(): void
    {
        $criteria = (new Criteria([$this->ids['session']]))
            ->addAssociation('players.media')->addAssociation('sessionGames.game');
        $session = $this->repository('session')->search($criteria, $this->context)->first();
        self::assertInstanceOf(SessionEntity::class, $session);
        self::assertSame('2026-12-14', $session->getStartDate()->format('Y-m-d'));
        self::assertCount(2, $session->getPlayers());
        self::assertCount(2, $session->getSessionGames());
        foreach ($session->getSessionGames() as $round) {
            self::assertSame('planned', $round->getStatus());
            self::assertInstanceOf(GameEntity::class, $round->getGame());
            self::assertSame([], $round->getGame()->getPointsScheme());
            self::assertTrue($round->getGame()->isActive());
        }
        $player = $session->getPlayers()->get($this->ids['player']);
        self::assertTrue($player->isActive());
        self::assertSame('2000-01-02', $player->getBirthday()->format('Y-m-d'));
        self::assertNull($player->getMedia());
        self::assertSame(2, $this->mappingCount());
    }

    public function testDuplicateResultsAreRejectedByUniqueKey(): void
    {
        $this->createResult();
        $this->expectException(UniqueConstraintViolationException::class);
        $this->connection->insert('mucki_fg_result', [
            'id' => Uuid::fromHexToBytes(Uuid::randomHex()),
            'session_game_id' => Uuid::fromHexToBytes($this->ids['round']),
            'player_id' => Uuid::fromHexToBytes($this->ids['player']),
            'place' => 2, 'points' => 0, 'created_at' => '2026-12-14 12:00:00.000',
        ]);
    }

    public function testGameUsedOnlyInPlannedSessionCannotBeDeleted(): void
    {
        $this->assertDeletionRestricted('game', $this->ids['game']);
    }

    public function testPlayerWithResultsCannotBeDeleted(): void
    {
        $this->createResult();
        $this->assertDeletionRestricted('player', $this->ids['player']);
    }

    public function testDeletingSessionCascadesButKeepsMasterData(): void
    {
        $this->createResult();
        $this->repository('session')->delete([['id' => $this->ids['session']]], $this->context);
        foreach (['session' => 'session', 'session_game' => 'round', 'result' => 'result'] as $entity => $id) {
            self::assertSame(0, $this->repository($entity)->searchIds(new Criteria([$this->ids[$id]]), $this->context)->getTotal());
        }
        self::assertSame(0, $this->repository('session_game')->searchIds(new Criteria([$this->ids['secondRound']]), $this->context)->getTotal());
        self::assertSame(0, $this->mappingCount());
        self::assertSame(1, $this->repository('player')->searchIds(new Criteria([$this->ids['player']]), $this->context)->getTotal());
        self::assertSame(1, $this->repository('game')->searchIds(new Criteria([$this->ids['game']]), $this->context)->getTotal());
    }

    public function testDeletingSessionGameCascadesResultsOnly(): void
    {
        $this->createResult();
        try {
            $this->repository('session_game')->delete([['id' => $this->ids['round']]], $this->context);
            self::fail('Deleting a session game with results must be blocked by the write guard.');
        } catch (WriteException $exception) {
            self::assertContains('FAMILY_GAMES_HAS_RESULTS', array_column(iterator_to_array($exception->getErrors(), false), 'code'));
        }
        self::assertSame(1, $this->repository('result')->searchIds(new Criteria([$this->ids['result']]), $this->context)->getTotal());

        $this->repository('result')->delete([['id' => $this->ids['result']]], $this->context);
        $this->repository('session_game')->delete([['id' => $this->ids['round']]], $this->context);
        self::assertSame(0, $this->repository('session_game')->searchIds(new Criteria([$this->ids['round']]), $this->context)->getTotal());
        self::assertSame(0, $this->repository('result')->searchIds(new Criteria([$this->ids['result']]), $this->context)->getTotal());
        self::assertSame(1, $this->repository('session')->searchIds(new Criteria([$this->ids['session']]), $this->context)->getTotal());
        self::assertSame(1, $this->repository('session_game')->searchIds(new Criteria([$this->ids['secondRound']]), $this->context)->getTotal());
    }

    public function testDeletingPlayerWithoutResultsRemovesOnlyMapping(): void
    {
        $this->repository('player')->delete([['id' => $this->ids['otherPlayer']]], $this->context);
        self::assertSame(1, $this->mappingCount());
        self::assertSame(1, $this->repository('session')->searchIds(new Criteria([$this->ids['session']]), $this->context)->getTotal());
    }

    public function testDeletingMediaClearsPlayerReference(): void
    {
        $mediaRepository = self::$kernel->getContainer()->get('media.repository');
        $mediaRepository->create([['id' => $this->ids['media'], 'private' => false]], $this->context);
        $this->repository('player')->update([['id' => $this->ids['player'], 'mediaId' => $this->ids['media']]], $this->context);
        $mediaRepository->delete([['id' => $this->ids['media']]], $this->context);
        self::assertNull($this->repository('player')->search(new Criteria([$this->ids['player']]), $this->context)->first()->getMediaId());
    }

    public function testTearDownRollsBackNestedTransactions(): void
    {
        $this->connection->beginTransaction();
        try {
            $this->tearDown();
            self::assertFalse($this->connection->isTransactionActive());
        } finally {
            while ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
        }
    }

    public function testAllRepositoriesAreRegistered(): void
    {
        foreach (['player', 'game', 'session', 'session_player', 'session_game', 'result'] as $name) {
            self::assertInstanceOf(EntityRepository::class, $this->repository($name));
        }
    }

    public function testForeignKeyDeleteRules(): void
    {
        $rules = $this->connection->fetchAllKeyValue(
            "SELECT CONSTRAINT_NAME, DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME LIKE 'fk.mucki_fg_%'",
        );
        ksort($rules);
        $expected = [
            'fk.mucki_fg_player.media' => 'SET NULL',
            'fk.mucki_fg_session_player.session' => 'CASCADE',
            'fk.mucki_fg_session_player.player' => 'CASCADE',
            'fk.mucki_fg_session_game.session' => 'CASCADE',
            'fk.mucki_fg_session_game.game' => 'RESTRICT',
            'fk.mucki_fg_result.session_game' => 'CASCADE',
            'fk.mucki_fg_result.player' => 'RESTRICT',
        ];
        ksort($expected);
        self::assertSame($expected, $rules);
    }

    protected function repository(string $entity): EntityRepository
    {
        return self::$kernel->getContainer()->get('mucki_fg_' . $entity . '.repository');
    }

    protected function createResult(): void
    {
        $this->repository('result')->create([[
            'id' => $this->ids['result'], 'sessionGameId' => $this->ids['round'],
            'playerId' => $this->ids['player'], 'place' => 1, 'points' => 7,
        ]], $this->context);
    }

    protected function mappingCount(): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM mucki_fg_session_player WHERE session_id = :id',
            ['id' => Uuid::fromHexToBytes($this->ids['session'])],
        );
    }

    protected function assertDeletionRestricted(string $entity, string $id): void
    {
        try {
            $this->repository($entity)->delete([['id' => $id]], $this->context);
            self::fail('Deletion must be restricted.');
        } catch (RestrictDeleteViolationException) {
            self::assertSame(1, $this->repository($entity)->searchIds(new Criteria([$id]), $this->context)->getTotal());
        }
    }
}
