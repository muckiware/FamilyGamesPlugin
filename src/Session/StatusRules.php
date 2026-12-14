<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Session;

class StatusRules
{
    public static function canMarkRunning(GameStatus $status): bool
    {
        return $status === GameStatus::PLANNED;
    }

    public static function statusAfterSave(GameStatus $current, int $newResultCount): GameStatus
    {
        if ($newResultCount > 0) {
            return GameStatus::PLAYED;
        }

        return $current === GameStatus::PLAYED ? GameStatus::PLANNED : $current;
    }

    public static function canUnmarkRunning(GameStatus $status): bool
    {
        return $status === GameStatus::RUNNING;
    }
}
