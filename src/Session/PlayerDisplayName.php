<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Session;

use FamilyGamesPlugin\Core\Content\Player\PlayerEntity;

/** Display name rule shared by player selection and standings. */
class PlayerDisplayName
{
    /** Nickname when it is non-empty (ignoring surrounding whitespace), otherwise the first name. */
    public static function of(PlayerEntity $player): string
    {
        $nickname = trim($player->getNickname() ?? '');

        return $nickname !== '' ? $nickname : $player->getFirstName();
    }

    /** Case-insensitive (UTF-8 lowercase) comparison, same order as StandingsRanker. */
    public static function compare(string $left, string $right): int
    {
        return strcmp(mb_strtolower($left, 'UTF-8'), mb_strtolower($right, 'UTF-8'));
    }
}
