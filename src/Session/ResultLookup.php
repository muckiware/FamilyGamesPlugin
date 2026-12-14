<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Session;

use Doctrine\DBAL\Connection;

/**
 * DBAL based result checks. The "has results" checks first lock the affected session game rows
 * (same lock order as SessionGameService: session game row, then result rows) and read results with a
 * locking read. Inside a DAL write transaction this keeps a concurrent result save from slipping in
 * between the guard check and the delete; outside a transaction the locks are released immediately.
 */
class ResultLookup implements ResultLookupInterface
{
    public function __construct(protected readonly Connection $connection) {}

    public function hasResultsForParticipant(string $sessionId, string $playerId): bool
    {
        $sessionId = IdNormalizer::normalize($sessionId);
        $playerId = IdNormalizer::normalize($playerId);
        if ($sessionId === null || $playerId === null) {
            return false;
        }
        $sessionBytes = IdNormalizer::toBytes($sessionId);
        $this->connection->fetchFirstColumn(
            'SELECT `id` FROM `mucki_fg_session_game` WHERE `session_id` = :sessionId ORDER BY `id` FOR UPDATE',
            ['sessionId' => $sessionBytes],
        );

        return $this->connection->fetchOne(
            'SELECT 1 FROM `mucki_fg_result` `result`
             INNER JOIN `mucki_fg_session_game` `session_game` ON `session_game`.`id` = `result`.`session_game_id`
             WHERE `session_game`.`session_id` = :sessionId AND `result`.`player_id` = :playerId
             LIMIT 1 FOR SHARE',
            ['sessionId' => $sessionBytes, 'playerId' => IdNormalizer::toBytes($playerId)],
        ) !== false;
    }

    public function hasResultsForSessionGame(string $sessionGameId): bool
    {
        $sessionGameId = IdNormalizer::normalize($sessionGameId);
        if ($sessionGameId === null) {
            return false;
        }
        $params = ['id' => IdNormalizer::toBytes($sessionGameId)];
        $this->connection->fetchOne('SELECT 1 FROM `mucki_fg_session_game` WHERE `id` = :id FOR UPDATE', $params);

        return $this->connection->fetchOne(
            'SELECT 1 FROM `mucki_fg_result` WHERE `session_game_id` = :id LIMIT 1 FOR SHARE',
            $params,
        ) !== false;
    }

    public function findSessionIdOfSessionGame(string $sessionGameId): ?string
    {
        $sessionGameId = IdNormalizer::normalize($sessionGameId);
        if ($sessionGameId === null) {
            return null;
        }
        $sessionId = $this->connection->fetchOne(
            'SELECT LOWER(HEX(`session_id`)) FROM `mucki_fg_session_game` WHERE `id` = :id',
            ['id' => IdNormalizer::toBytes($sessionGameId)],
        );

        return $sessionId === false ? null : (string) $sessionId;
    }
}
