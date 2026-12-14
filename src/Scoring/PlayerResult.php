<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Scoring;

class PlayerResult
{
    public function __construct(
        public readonly string $playerId,
        public readonly int $place,
        public readonly int $points,
    ) {}
}
