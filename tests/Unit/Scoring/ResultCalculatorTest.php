<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Tests\Unit\Scoring;

use FamilyGamesPlugin\Scoring\PlacementNormalizer;
use FamilyGamesPlugin\Scoring\PlayerResult;
use FamilyGamesPlugin\Scoring\PointsScheme;
use FamilyGamesPlugin\Scoring\ResultCalculator;
use PHPUnit\Framework\TestCase;

class ResultCalculatorTest extends TestCase
{
    public function testSpecTieExample(): void
    {
        $scheme = PointsScheme::fromArray([
            ['place' => 1, 'points' => 7],
            ['place' => 2, 'points' => 6],
            ['place' => 3, 'points' => 5],
            ['place' => 4, 'points' => 4],
        ]);
        $results = (new ResultCalculator(new PlacementNormalizer()))->calculate(
            $scheme,
            ['ben' => 2, 'anna' => 2, 'opa' => 3, 'eva' => 1],
        );

        self::assertSame([
            ['eva', 1, 7],
            ['anna', 2, 6],
            ['ben', 2, 6],
            ['opa', 4, 4],
        ], $this->resultValues($results));
    }

    public function testPlaceBeyondSchemeGivesZero(): void
    {
        $scheme = PointsScheme::fromArray([
            ['place' => 1, 'points' => 7],
            ['place' => 2, 'points' => 6],
            ['place' => 3, 'points' => 5],
            ['place' => 4, 'points' => 4],
        ]);
        $results = (new ResultCalculator(new PlacementNormalizer()))->calculate(
            $scheme,
            ['e' => 5, 'c' => 3, 'a' => 1, 'd' => 4, 'b' => 2],
        );

        self::assertSame([
            ['a', 1, 7], ['b', 2, 6], ['c', 3, 5], ['d', 4, 4], ['e', 5, 0],
        ], $this->resultValues($results));
    }

    public function testEmptySchemeGivesZeroForEveryPlayer(): void
    {
        $results = (new ResultCalculator(new PlacementNormalizer()))->calculate(
            PointsScheme::fromArray([]),
            ['b' => 3, 'c' => 3, 'a' => 1],
        );

        self::assertSame([
            ['a', 1, 0], ['b', 2, 0], ['c', 2, 0],
        ], $this->resultValues($results));
    }

    public function testEmptyPlacementsGiveNoResults(): void
    {
        $scheme = PointsScheme::fromArray([['place' => 1, 'points' => 7]]);

        self::assertSame([], (new ResultCalculator(new PlacementNormalizer()))->calculate($scheme, []));
    }

    public function testPointsAreLookedUpAfterClosingGaps(): void
    {
        $scheme = PointsScheme::fromArray([['place' => 1, 'points' => 7], ['place' => 2, 'points' => 6]]);
        $results = (new ResultCalculator(new PlacementNormalizer()))->calculate($scheme, ['b' => 3, 'a' => 1]);

        self::assertSame([['a', 1, 7], ['b', 2, 6]], $this->resultValues($results));
    }

    public function testResultPointsRemainASnapshotWhenSchemeChanges(): void
    {
        $calculator = new ResultCalculator(new PlacementNormalizer());
        $rows = [['place' => 1, 'points' => 7]];
        $results = $calculator->calculate(PointsScheme::fromArray($rows), ['anna' => 1]);
        $rows[0]['points'] = 99;
        $newResults = $calculator->calculate(PointsScheme::fromArray($rows), ['anna' => 1]);

        self::assertSame([['anna', 1, 7]], $this->resultValues($results));
        self::assertSame([['anna', 1, 99]], $this->resultValues($newResults));
    }

    public function testPlayerResultPropertiesAreReadonly(): void
    {
        foreach (['playerId', 'place', 'points'] as $property) {
            self::assertTrue((new \ReflectionProperty(PlayerResult::class, $property))->isReadOnly());
        }
    }

    /**
     * @param list<PlayerResult> $results
     * @return list<array{string, int, int}>
     */
    protected function resultValues(array $results): array
    {
        return array_map(
            static fn (PlayerResult $result): array => [$result->playerId, $result->place, $result->points],
            $results,
        );
    }
}
