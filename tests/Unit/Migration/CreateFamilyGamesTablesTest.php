<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Tests\Unit\Migration;

use Doctrine\DBAL\Connection;
use FamilyGamesPlugin\Migration\Migration1797238800CreateFamilyGamesTables;
use PHPUnit\Framework\TestCase;

class CreateFamilyGamesTablesTest extends TestCase
{
    public function testCreatesOnlyTheSixPluginTablesNonDestructively(): void
    {
        $sql = [];
        $connection = $this->createMock(Connection::class);
        $connection->method('executeStatement')->willReturnCallback(static function (string $statement) use (&$sql): int {
            $sql[] = $statement;
            return 0;
        });
        $migration = new Migration1797238800CreateFamilyGamesTables();
        self::assertSame(1797238800, $migration->getCreationTimestamp());
        $migration->update($connection);
        self::assertCount(6, $sql);
        foreach (['player', 'game', 'session', 'session_player', 'session_game', 'result'] as $index => $name) {
            self::assertStringContainsString('CREATE TABLE IF NOT EXISTS `mucki_fg_' . $name . '`', $sql[$index]);
            self::assertStringContainsString('`created_at` DATETIME(3) NOT NULL', $sql[$index]);
            self::assertStringContainsString('`updated_at` DATETIME(3) NULL', $sql[$index]);
            self::assertStringContainsString('ENGINE=InnoDB', $sql[$index]);
            self::assertStringNotContainsString('DROP ', $sql[$index]);
        }
        self::assertStringContainsString('ON DELETE SET NULL', $sql[0]);
        self::assertStringContainsString('PRIMARY KEY (`session_id`, `player_id`)', $sql[3]);
        self::assertStringContainsString('(`session_id`, `position`)', $sql[4]);
        self::assertStringContainsString('ON DELETE RESTRICT', $sql[4]);
        self::assertStringContainsString('UNIQUE KEY `uniq.mucki_fg_result.game_player` (`session_game_id`, `player_id`)', $sql[5]);
        self::assertStringContainsString('ON DELETE RESTRICT', $sql[5]);
    }

    public function testDestructiveUpdateDoesNotRemoveData(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('executeStatement');

        (new Migration1797238800CreateFamilyGamesTables())->updateDestructive($connection);
    }
}
