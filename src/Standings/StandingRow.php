<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Standings;

class StandingRow
{
    public function __construct(
        public readonly string $playerId,
        public readonly string $displayName,
        public readonly ?string $mediaUrl,
        public readonly int $points,
        public readonly int $gamesPlayed,
        public readonly int $rank,
        public readonly ?string $gender = null,
    ) {}
}
