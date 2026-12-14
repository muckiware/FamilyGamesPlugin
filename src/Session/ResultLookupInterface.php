<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Session;

/** Read access to result rows for guards and UI checks. Invalid ids are treated as "nothing found". */
interface ResultLookupInterface
{
    public function hasResultsForParticipant(string $sessionId, string $playerId): bool;

    public function hasResultsForSessionGame(string $sessionGameId): bool;

    /** Lowercase hex session id of an existing session game, null if it does not exist. */
    public function findSessionIdOfSessionGame(string $sessionGameId): ?string;
}
