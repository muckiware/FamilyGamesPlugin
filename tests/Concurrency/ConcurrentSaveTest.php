<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Tests\Concurrency;

use Doctrine\DBAL\Connection;
use FamilyGamesPlugin\Scoring\PlacementNormalizer;
use FamilyGamesPlugin\Scoring\ResultCalculator;
use FamilyGamesPlugin\Session\FamilyGamesException;
use FamilyGamesPlugin\Session\SessionGameService;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Adapter\Database\MySQLFactory;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Plugin\KernelPluginLoader\DbalKernelPluginLoader;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Kernel;

/**
 * Real two-connection proofs with COMMITTED fixtures (a second connection cannot see uncommitted rows).
 * Opt-in (FAMILY_GAMES_CONCURRENCY_TEST=1) and DDEV only. Only the random ids created here are deleted.
 */
class ConcurrentSaveTest extends TestCase
{
    protected const LABEL = 'FG Task5 Concurrency';
    protected const DEADLINE_SECONDS = 60;

    protected static Kernel $kernel;
    protected Connection $connection;
    protected Context $context;
    /** @var array<string, string> */
    protected array $ids = [];
    /** @var resource|null */
    protected $child = null;
    /** @var array<int, resource> */
    protected array $pipes = [];
    /** @var list<Connection> */
    protected array $probes = [];

    public static function setUpBeforeClass(): void
    {
        if (!self::enabled()) {
            return;
        }
        $loader = require dirname(__DIR__, 5) . '/vendor/autoload.php';
        self::$kernel = KernelFactory::create(
            environment: 'dev', debug: true, classLoader: $loader,
            pluginLoader: new DbalKernelPluginLoader($loader, null, Kernel::getConnection()),
        );
        self::$kernel->boot();
    }

    public static function tearDownAfterClass(): void
    {
        if (isset(self::$kernel)) {
            self::$kernel->shutdown();
        }
    }

    protected static function enabled(): bool
    {
        return getenv('FAMILY_GAMES_CONCURRENCY_TEST') === '1' && getenv('IS_DDEV_PROJECT') === 'true';
    }

    protected function setUp(): void
    {
        if (!self::enabled()) {
            self::markTestSkipped('Opt-in: run inside DDEV with FAMILY_GAMES_CONCURRENCY_TEST=1.');
        }
        $this->connection = self::$kernel->getContainer()->get(Connection::class);
        self::assertFalse($this->connection->isTransactionActive(), 'fixtures must be committed');
        $this->context = Context::createCLIContext();
        foreach (['anna', 'ben', 'game', 'session', 'round'] as $name) {
            $this->ids[$name] = Uuid::randomHex();
        }
        $this->repository('player')->create([
            ['id' => $this->ids['anna'], 'firstName' => 'Anna', 'lastName' => self::LABEL],
            ['id' => $this->ids['ben'], 'firstName' => 'Ben', 'lastName' => self::LABEL],
        ], $this->context);
        $this->repository('game')->create([['id' => $this->ids['game'], 'name' => self::LABEL, 'pointsScheme' => [
            ['place' => 1, 'points' => 7], ['place' => 2, 'points' => 6],
        ]]], $this->context);
        $this->repository('session')->create([[
            'id' => $this->ids['session'], 'startDate' => '2026-12-14', 'title' => self::LABEL,
            'players' => [['id' => $this->ids['anna']], ['id' => $this->ids['ben']]],
            'sessionGames' => [['id' => $this->ids['round'], 'gameId' => $this->ids['game'], 'position' => 1]],
        ]], $this->context);
    }

    protected function tearDown(): void
    {
        if ($this->ids === []) {
            return;
        }
        try {
            while ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
            $this->reapChild();
            foreach ($this->probes as $probe) {
                $probe->close();
            }
        } finally {
            $this->deleteOwnedFixtures();
        }
    }

    public function testOverlappingSaveWaitsForLockAndLaterSaveReplacesRows(): void
    {
        $this->connection->beginTransaction();
        $this->service()->saveResult($this->ids['session'], $this->ids['round'], [$this->ids['anna'] => 1, $this->ids['ben'] => 2], $this->context);

        $this->assertRowLockedForOtherConnections();

        // Counter-probe: the real save path in another process times out on the held lock (1 s timeout).
        $this->startChild('short-lock-timeout');
        $this->waitForLine('LOCKING ');
        $counterProbe = $this->waitForLine('DONE', 'ERROR');
        self::assertStringContainsString('Lock wait timeout', $counterProbe);
        $this->reapChild();
        self::assertSame([[$this->ids['anna'], 1, 7], [$this->ids['ben'], 2, 6]], $this->ownResults(), 'first save intact');

        $this->startChild();
        $childConnectionId = $this->waitForLine('LOCKING ');
        $this->assertChildWaitsForLock((int) substr($childConnectionId, 8));
        self::assertTrue(proc_get_status($this->child)['running'], 'child must still be blocked before commit');

        $this->connection->commit();
        $output = $this->waitForLine('DONE', 'ERROR');
        self::assertSame('DONE', $output, 'second save must complete after the first commit');

        self::assertSame([[$this->ids['ben'], 1, 7], [$this->ids['anna'], 2, 6]], $this->committedResults());
        self::assertSame('played', $this->probe()->fetchOne(
            'SELECT status FROM mucki_fg_session_game WHERE id = :id',
            ['id' => Uuid::fromHexToBytes($this->ids['round'])],
        ));
    }

    public function testRemovalCommittedAfterSnapshotIsHonouredByCurrentRead(): void
    {
        $sessionBytes = Uuid::fromHexToBytes($this->ids['session']);
        $this->connection->beginTransaction();
        $countSql = 'SELECT COUNT(*) FROM mucki_fg_session_player WHERE session_id = :id';
        self::assertSame(2, (int) $this->connection->fetchOne($countSql, ['id' => $sessionBytes]), 'snapshot established');

        $deleted = $this->probe()->executeStatement(
            'DELETE FROM mucki_fg_session_player WHERE session_id = :s AND player_id = :p',
            ['s' => $sessionBytes, 'p' => Uuid::fromHexToBytes($this->ids['ben'])],
        );
        self::assertSame(1, $deleted);
        self::assertSame(2, (int) $this->connection->fetchOne($countSql, ['id' => $sessionBytes]), 'parent snapshot is stale');

        try {
            $this->service()->saveResult($this->ids['session'], $this->ids['round'], [$this->ids['ben'] => 1], $this->context);
            self::fail('Removed participant must be rejected');
        } catch (FamilyGamesException $exception) {
            self::assertSame(FamilyGamesException::NOT_PARTICIPANT, $exception->getErrorCode());
        }
        $this->connection->rollBack();
        self::assertSame([], $this->committedResults());
    }

    protected function assertRowLockedForOtherConnections(): void
    {
        $probe = $this->probe();
        $probe->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');
        try {
            $probe->fetchOne(
                'SELECT id FROM mucki_fg_session_game WHERE id = :id FOR UPDATE NOWAIT',
                ['id' => Uuid::fromHexToBytes($this->ids['round'])],
            );
            self::fail('Session game row must be locked by the first save');
        } catch (\Doctrine\DBAL\Exception $exception) {
            self::assertMatchesRegularExpression('/3572|NOWAIT|lock/i', $exception->getMessage());
        }
    }

    /**
     * INNODB_TRX needs the PROCESS privilege, which the DDEV db user lacks; PROCESSLIST shows threads of the
     * same account. The child must be executing the session game FOR UPDATE query for >= 2 s without finishing.
     */
    protected function assertChildWaitsForLock(int $childConnectionId): void
    {
        $deadline = microtime(true) + 15;
        $observedSince = null;
        do {
            $info = (string) $this->probe()->fetchOne(
                'SELECT INFO FROM information_schema.PROCESSLIST WHERE ID = :id',
                ['id' => $childConnectionId],
            );
            $waiting = str_contains($info, 'mucki_fg_session_game') && str_contains($info, 'FOR UPDATE');
            $observedSince = $waiting ? ($observedSince ?? microtime(true)) : null;
            if ($observedSince !== null && microtime(true) - $observedSince >= 2.0) {
                return;
            }
            usleep(100_000);
        } while (microtime(true) < $deadline && proc_get_status($this->child)['running']);
        self::fail('Child connection ' . $childConnectionId . ' was not observed waiting in the locking query');
    }

    /** @return list<array{string, int, int}> */
    protected function ownResults(): array
    {
        $rows = $this->connection->fetchAllNumeric(
            'SELECT LOWER(HEX(player_id)), place, points FROM mucki_fg_result WHERE session_game_id = :id ORDER BY place, player_id',
            ['id' => Uuid::fromHexToBytes($this->ids['round'])],
        );

        return array_map(static fn (array $row): array => [(string) $row[0], (int) $row[1], (int) $row[2]], $rows);
    }

    protected function startChild(string $mode = ''): void
    {
        $script = __DIR__ . '/Helper/concurrent-save.php';
        $command = [\PHP_BINARY, $script, $this->ids['session'], $this->ids['round'], $this->ids['ben'], $this->ids['anna'], $mode];
        $this->child = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $this->pipes);
        self::assertIsResource($this->child);
        stream_set_blocking($this->pipes[1], false);
    }

    protected function waitForLine(string ...$prefixes): string
    {
        $deadline = microtime(true) + self::DEADLINE_SECONDS;
        $buffer = '';
        while (microtime(true) < $deadline) {
            $buffer .= (string) stream_get_contents($this->pipes[1]);
            foreach (explode("\n", $buffer) as $line) {
                foreach ($prefixes as $prefix) {
                    if (str_starts_with($line, $prefix)) {
                        return $line;
                    }
                }
            }
            if (!proc_get_status($this->child)['running'] && !str_contains($buffer, "\n")) {
                break;
            }
            usleep(50_000);
        }
        self::fail('Child output without ' . implode('/', $prefixes) . ': ' . $buffer . (string) stream_get_contents($this->pipes[2]));
    }

    protected function reapChild(): void
    {
        if ($this->child === null) {
            return;
        }
        if (proc_get_status($this->child)['running']) {
            proc_terminate($this->child, 9);
        }
        foreach ($this->pipes as $pipe) {
            fclose($pipe);
        }
        proc_close($this->child);
        $this->child = null;
    }

    protected function deleteOwnedFixtures(): void
    {
        // Session delete cascades only its own mappings, session games and results (all owned).
        $this->repository('session')->delete([['id' => $this->ids['session']]], $this->context);
        $this->repository('player')->delete([['id' => $this->ids['anna']], ['id' => $this->ids['ben']]], $this->context);
        $this->repository('game')->delete([['id' => $this->ids['game']]], $this->context);
        $remaining = (int) $this->connection->fetchOne(
            'SELECT (SELECT COUNT(*) FROM mucki_fg_player WHERE id IN (:a, :b))
                  + (SELECT COUNT(*) FROM mucki_fg_game WHERE id = :g)
                  + (SELECT COUNT(*) FROM mucki_fg_session WHERE id = :s)
                  + (SELECT COUNT(*) FROM mucki_fg_session_game WHERE id = :r)
                  + (SELECT COUNT(*) FROM mucki_fg_result WHERE session_game_id = :r)',
            array_map(static fn (string $id): string => Uuid::fromHexToBytes($id), [
                'a' => $this->ids['anna'], 'b' => $this->ids['ben'], 'g' => $this->ids['game'],
                's' => $this->ids['session'], 'r' => $this->ids['round'],
            ]),
        );
        $this->ids = [];
        self::assertSame(0, $remaining, 'owned concurrency fixtures must be removed');
    }

    /** @return list<array{string, int, int}> committed result rows, read by an independent connection */
    protected function committedResults(): array
    {
        $rows = $this->probe()->fetchAllNumeric(
            'SELECT LOWER(HEX(player_id)), place, points FROM mucki_fg_result WHERE session_game_id = :id ORDER BY place, player_id',
            ['id' => Uuid::fromHexToBytes($this->ids['round'])],
        );

        return array_map(static fn (array $row): array => [(string) $row[0], (int) $row[1], (int) $row[2]], $rows);
    }

    protected function probe(): Connection
    {
        return $this->probes[0] ??= MySQLFactory::create();
    }

    protected function service(): SessionGameService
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
}
