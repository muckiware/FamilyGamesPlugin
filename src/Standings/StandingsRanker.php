<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Standings;

class StandingsRanker
{
    /**
     * @param list<array{playerId: string, displayName: string, mediaUrl: ?string, gender?: ?string, points: int, gamesPlayed: int}> $rows
     * @return list<StandingRow>
     */
    public function rank(array $rows): array
    {
        usort($rows, static fn (array $left, array $right): int =>
            ($right['points'] <=> $left['points'])
            ?: strcmp(
                mb_strtolower($left['displayName'], 'UTF-8'),
                mb_strtolower($right['displayName'], 'UTF-8'),
            ),
        );

        $standings = [];
        $previousPoints = null;
        $rank = 0;
        foreach ($rows as $index => $row) {
            if ($row['points'] !== $previousPoints) {
                $rank = $index + 1;
            }
            $standings[] = new StandingRow(
                $row['playerId'], $row['displayName'], $row['mediaUrl'],
                $row['points'], $row['gamesPlayed'], $rank, $row['gender'] ?? null,
            );
            $previousPoints = $row['points'];
        }

        return $standings;
    }
}
