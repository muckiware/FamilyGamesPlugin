<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

class Migration1797238800CreateFamilyGamesTables extends MigrationStep
{
    public function getCreationTimestamp(): int { return 1797238800; }

    public function update(Connection $connection): void
    {
        $this->createPlayer($connection);
        $this->createGame($connection);
        $this->createSession($connection);
        $this->createSessionPlayer($connection);
        $this->createSessionGame($connection);
        $this->createResult($connection);
    }

    public function updateDestructive(Connection $connection): void {}

    protected function createPlayer(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `mucki_fg_player` (
                `id` BINARY(16) NOT NULL,
                `last_name` VARCHAR(255) NOT NULL,
                `first_name` VARCHAR(255) NOT NULL,
                `nickname` VARCHAR(255) NULL,
                `birthday` DATE NULL,
                `media_id` BINARY(16) NULL,
                `gender` VARCHAR(16) NULL,
                `active` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                CONSTRAINT `fk.mucki_fg_player.media` FOREIGN KEY (`media_id`)
                    REFERENCES `media` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    protected function createGame(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `mucki_fg_game` (
                `id` BINARY(16) NOT NULL,
                `name` VARCHAR(255) NOT NULL,
                `description` LONGTEXT NULL,
                `active` TINYINT(1) NOT NULL DEFAULT 1,
                `points_scheme` JSON NOT NULL DEFAULT (JSON_ARRAY()),
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    protected function createSession(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `mucki_fg_session` (
                `id` BINARY(16) NOT NULL,
                `start_date` DATE NOT NULL,
                `title` VARCHAR(255) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    protected function createSessionPlayer(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `mucki_fg_session_player` (
                `session_id` BINARY(16) NOT NULL,
                `player_id` BINARY(16) NOT NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`session_id`, `player_id`),
                CONSTRAINT `fk.mucki_fg_session_player.session` FOREIGN KEY (`session_id`)
                    REFERENCES `mucki_fg_session` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.mucki_fg_session_player.player` FOREIGN KEY (`player_id`)
                    REFERENCES `mucki_fg_player` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    protected function createSessionGame(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `mucki_fg_session_game` (
                `id` BINARY(16) NOT NULL,
                `session_id` BINARY(16) NOT NULL,
                `game_id` BINARY(16) NOT NULL,
                `status` VARCHAR(16) NOT NULL DEFAULT 'planned',
                `position` INT NOT NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                KEY `idx.mucki_fg_session_game.position` (`session_id`, `position`),
                CONSTRAINT `fk.mucki_fg_session_game.session` FOREIGN KEY (`session_id`)
                    REFERENCES `mucki_fg_session` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.mucki_fg_session_game.game` FOREIGN KEY (`game_id`)
                    REFERENCES `mucki_fg_game` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    protected function createResult(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `mucki_fg_result` (
                `id` BINARY(16) NOT NULL,
                `session_game_id` BINARY(16) NOT NULL,
                `player_id` BINARY(16) NOT NULL,
                `place` INT NOT NULL,
                `points` INT NOT NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.mucki_fg_result.game_player` (`session_game_id`, `player_id`),
                CONSTRAINT `fk.mucki_fg_result.session_game` FOREIGN KEY (`session_game_id`)
                    REFERENCES `mucki_fg_session_game` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.mucki_fg_result.player` FOREIGN KEY (`player_id`)
                    REFERENCES `mucki_fg_player` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }
}
