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
use FamilyGamesPlugin\Session\ResultLookup;
use FamilyGamesPlugin\Session\ResultLookupInterface;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Uuid\Uuid;

class ResultLookupTest extends TestCase
{
    protected const SESSION = '0190a0b0c0d0e0f00000000000000001';
    protected const SESSION_GAME = '0190a0b0c0d0e0f00000000000000003';
    protected const PLAYER = '0190a0b0c0d0e0f000000000000000a1';

    /** @var list<array{string, string, array<string, mixed>}> */
    protected array $queries = [];
    /** @var array<string, mixed> */
    protected array $answers = [];

    public function testParticipantLookupLocksSessionGamesThenFindsResultsOfThatSession(): void
    {
        $this->answers = ['fetchOne' => 1];

        self::assertTrue($this->lookup()->hasResultsForParticipant(strtoupper(self::SESSION), self::PLAYER));

        self::assertCount(2, $this->queries);
        [$lockMethod, $lockSql, $lockParams] = $this->queries[0];
        self::assertSame('fetchFirstColumn', $lockMethod);
        self::assertStringContainsString('mucki_fg_session_game', $lockSql);
        self::assertStringContainsString('FOR UPDATE', $lockSql);
        self::assertSame(['sessionId' => Uuid::fromHexToBytes(self::SESSION)], $lockParams);
        [, $sql, $params] = $this->queries[1];
        self::assertStringContainsString('`session_id` = :sessionId', $sql);
        self::assertStringContainsString('`player_id` = :playerId', $sql);
        self::assertSame(
            ['sessionId' => Uuid::fromHexToBytes(self::SESSION), 'playerId' => Uuid::fromHexToBytes(self::PLAYER)],
            $params,
        );
    }

    public function testParticipantLookupReturnsFalseWithoutRows(): void
    {
        $this->answers = ['fetchOne' => false];

        self::assertFalse($this->lookup()->hasResultsForParticipant(self::SESSION, self::PLAYER));
    }

    public function testSessionGameLookupLocksRowAndChecksResults(): void
    {
        $this->answers = ['fetchOne' => '1'];

        self::assertTrue($this->lookup()->hasResultsForSessionGame(self::SESSION_GAME));

        self::assertStringContainsString('FOR UPDATE', $this->queries[0][1]);
        self::assertStringContainsString('mucki_fg_session_game', $this->queries[0][1]);
        self::assertStringContainsString('mucki_fg_result', $this->queries[1][1]);
        self::assertSame(['id' => Uuid::fromHexToBytes(self::SESSION_GAME)], $this->queries[1][2]);
    }

    public function testSessionIdOfSessionGame(): void
    {
        $this->answers = ['fetchOne' => self::SESSION];

        self::assertSame(self::SESSION, $this->lookup()->findSessionIdOfSessionGame(self::SESSION_GAME));
        self::assertSame(['id' => Uuid::fromHexToBytes(self::SESSION_GAME)], $this->queries[0][2]);

        $this->answers = ['fetchOne' => false];
        self::assertNull($this->lookup()->findSessionIdOfSessionGame(self::SESSION_GAME));
    }

    public function testInvalidIdsNeverReachSql(): void
    {
        $lookup = $this->lookup();

        self::assertFalse($lookup->hasResultsForParticipant('invalid', self::PLAYER));
        self::assertFalse($lookup->hasResultsForParticipant(self::SESSION, substr(self::PLAYER, 0, 30)));
        self::assertFalse($lookup->hasResultsForSessionGame(''));
        self::assertNull($lookup->findSessionIdOfSessionGame('zz' . substr(self::SESSION_GAME, 2)));
        self::assertSame([], $this->queries);
    }

    protected function lookup(): ResultLookupInterface
    {
        $connection = $this->createMock(Connection::class);
        foreach (['fetchOne', 'fetchFirstColumn'] as $method) {
            $connection->method($method)->willReturnCallback(function (string $sql, array $params) use ($method): mixed {
                $this->queries[] = [$method, $sql, $params];

                return $this->answers[$method] ?? ($method === 'fetchFirstColumn' ? [] : false);
            });
        }

        return new ResultLookup($connection);
    }
}
