<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Scoring;

class PlacementNormalizer
{
    /**
     * @param array<string, int> $placesByPlayerId
     * @return array<string, int>
     */
    public function normalize(array $placesByPlayerId): array
    {
        $normalized = [];

        foreach ($placesByPlayerId as $playerId => $place) {
            $rank = 1;
            foreach ($placesByPlayerId as $otherPlace) {
                if ($otherPlace < $place) {
                    ++$rank;
                }
            }
            $normalized[$playerId] = $rank;
        }

        return $normalized;
    }
}
