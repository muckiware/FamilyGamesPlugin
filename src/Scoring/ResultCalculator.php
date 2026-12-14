<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Scoring;

class ResultCalculator
{
    public function __construct(protected readonly PlacementNormalizer $placementNormalizer) {}

    /**
     * @param array<string, int> $placesByPlayerId
     * @return list<PlayerResult>
     */
    public function calculate(PointsScheme $scheme, array $placesByPlayerId): array
    {
        $results = [];
        foreach ($this->placementNormalizer->normalize($placesByPlayerId) as $playerId => $place) {
            $results[] = new PlayerResult($playerId, $place, $scheme->pointsForPlace($place));
        }

        usort($results, static fn (PlayerResult $left, PlayerResult $right): int =>
            ($left->place <=> $right->place) ?: strcmp($left->playerId, $right->playerId),
        );

        return $results;
    }
}
