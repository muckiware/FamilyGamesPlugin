<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Tests\Concurrency\Helper;

use FamilyGamesPlugin\Session\GameStatus;
use FamilyGamesPlugin\Session\SessionGameService;

/**
 * Test-only: prints "LOCKING <mysql connection id>" immediately before the real locking query,
 * so the parent test can inspect InnoDB lock waits of exactly this connection.
 */
class LockMarkingSessionGameService extends SessionGameService
{
    protected function lockSessionGame(string $sessionId, string $sessionGameId): GameStatus
    {
        $connectionId = (string) $this->connection->fetchOne('SELECT CONNECTION_ID()');
        fwrite(\STDOUT, 'LOCKING ' . $connectionId . "\n");
        fflush(\STDOUT);

        return parent::lockSessionGame($sessionId, $sessionGameId);
    }
}
