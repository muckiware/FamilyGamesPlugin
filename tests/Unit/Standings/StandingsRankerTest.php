<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Tests\Unit\Standings;

use FamilyGamesPlugin\Standings\StandingRow;
use FamilyGamesPlugin\Standings\StandingsRanker;
use PHPUnit\Framework\TestCase;

class StandingsRankerTest extends TestCase
{
    public function testTiesShareRank(): void
    {
        $results = (new StandingsRanker())->rank([
            $this->player('opa', 'Opa', 6),
            $this->player('carl', 'Carl', 12),
            $this->player('anna', 'Anna', 13),
            $this->player('ben', 'Ben', 12),
        ]);

        self::assertSame([
            ['anna', 1, 13], ['ben', 2, 12], ['carl', 2, 12], ['opa', 4, 6],
        ], $this->rankValues($results));
    }

    public function testNamesAreSortedCaseInsensitivelyWithUmlauts(): void
    {
        $results = (new StandingsRanker())->rank([
            $this->player('ozlem', 'Özlem', 12),
            $this->player('ozkan', 'özkan', 12),
        ]);

        self::assertSame([['ozkan', 1, 12], ['ozlem', 1, 12]], $this->rankValues($results));
    }

    public function testNamesAreSortedCaseInsensitively(): void
    {
        $results = (new StandingsRanker())->rank([
            $this->player('ben', 'Ben', 12),
            $this->player('anna', 'anna', 12),
        ]);

        self::assertSame([['anna', 1, 12], ['ben', 1, 12]], $this->rankValues($results));
    }

    public function testZeroPointPlayersAreListed(): void
    {
        $results = (new StandingsRanker())->rank([
            $this->player('ben', 'Ben', 0, 0),
            $this->player('anna', 'Anna', 7),
        ]);

        self::assertSame([['anna', 1, 7], ['ben', 2, 0]], $this->rankValues($results));
        self::assertSame(0, $results[1]->gamesPlayed);
    }

    public function testAllZeroPointPlayersShareFirstRank(): void
    {
        $results = (new StandingsRanker())->rank([
            $this->player('ben', 'Ben', 0, 2),
            $this->player('anna', 'Anna', 0, 0),
        ]);

        self::assertSame([['anna', 1, 0], ['ben', 1, 0]], $this->rankValues($results));
    }

    public function testLeadingTieSkipsSecondRank(): void
    {
        $results = (new StandingsRanker())->rank([
            $this->player('carl', 'Carl', 4),
            $this->player('ben', 'Ben', 6, 9),
            $this->player('anna', 'Anna', 6, 1),
        ]);

        self::assertSame([['anna', 1, 6], ['ben', 1, 6], ['carl', 3, 4]], $this->rankValues($results));
    }

    public function testEmptyStandings(): void
    {
        self::assertSame([], (new StandingsRanker())->rank([]));
    }

    public function testPlayerMetadataAndInputArePreserved(): void
    {
        $player = [
            'playerId' => 'player-1', 'displayName' => 'Opa',
            'mediaUrl' => '/media/opa.png', 'points' => 17, 'gamesPlayed' => 4,
        ];
        $rows = [$this->player('anna', 'Anna', 2), $player + ['gender' => 'male']];
        $original = $rows;
        $results = (new StandingsRanker())->rank($rows);

        self::assertSame($player + ['rank' => 1, 'gender' => 'male'], get_object_vars($results[0]));
        self::assertNull($results[1]->mediaUrl);
        self::assertSame($original, $rows);
    }

    public function testStandingRowPropertiesAreReadonly(): void
    {
        foreach (['playerId', 'displayName', 'mediaUrl', 'points', 'gamesPlayed', 'rank'] as $property) {
            self::assertTrue((new \ReflectionProperty(StandingRow::class, $property))->isReadOnly());
        }
    }

    /** @return array{playerId: string, displayName: string, mediaUrl: ?string, points: int, gamesPlayed: int} */
    protected function player(string $id, string $name, int $points, int $gamesPlayed = 1): array
    {
        return ['playerId' => $id, 'displayName' => $name, 'mediaUrl' => null, 'points' => $points, 'gamesPlayed' => $gamesPlayed];
    }

    /**
     * @param list<StandingRow> $rows
     * @return list<array{string, int, int}>
     */
    protected function rankValues(array $rows): array
    {
        return array_map(static fn (StandingRow $row): array => [$row->playerId, $row->rank, $row->points], $rows);
    }
}
