<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Tests\Unit\Scoring;

use FamilyGamesPlugin\Scoring\InvalidPointsSchemeException;
use FamilyGamesPlugin\Scoring\PointsScheme;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PointsSchemeTest extends TestCase
{
    public function testEmptySchemeGivesZero(): void
    {
        $scheme = PointsScheme::fromArray([]);

        self::assertSame(0, $scheme->pointsForPlace(1));
        self::assertSame([], $scheme->toArray());
    }

    public function testZeroPointsAndNonDescendingSchemesAreValid(): void
    {
        $rows = [['place' => 1, 'points' => 0], ['place' => 2, 'points' => 9]];
        $scheme = PointsScheme::fromArray($rows);

        self::assertSame(0, $scheme->pointsForPlace(1));
        self::assertSame(9, $scheme->pointsForPlace(2));
        self::assertSame($rows, $scheme->toArray());
    }

    public function testUnknownPlacesGiveZero(): void
    {
        $scheme = PointsScheme::fromArray([['place' => 1, 'points' => 7]]);

        foreach ([PHP_INT_MIN, -1, 0, 2, PHP_INT_MAX] as $place) {
            self::assertSame(0, $scheme->pointsForPlace($place));
        }
    }

    /** @param array<mixed> $rows */
    #[DataProvider('invalidRows')]
    public function testRejectsInvalid(array $rows): void
    {
        $this->expectException(InvalidPointsSchemeException::class);

        PointsScheme::fromArray($rows);
    }

    /** @return iterable<string, array{array<mixed>}> */
    public static function invalidRows(): iterable
    {
        yield 'starts at two' => [[['place' => 2, 'points' => 7]]];
        yield 'gap' => [[['place' => 1, 'points' => 7], ['place' => 3, 'points' => 5]]];
        yield 'duplicate' => [[['place' => 1, 'points' => 7], ['place' => 1, 'points' => 6]]];
        yield 'reversed' => [[['place' => 2, 'points' => 7], ['place' => 1, 'points' => 6]]];
        yield 'negative points' => [[['place' => 1, 'points' => -1]]];
        yield 'missing points' => [[['place' => 1]]];
        yield 'missing place' => [[['points' => 7]]];
        yield 'string points' => [[['place' => 1, 'points' => '7']]];
        yield 'float points' => [[['place' => 1, 'points' => 7.0]]];
        yield 'boolean points' => [[['place' => 1, 'points' => true]]];
        yield 'null points' => [[['place' => 1, 'points' => null]]];
        yield 'string place' => [[['place' => '1', 'points' => 7]]];
        yield 'float place' => [[['place' => 1.0, 'points' => 7]]];
        yield 'boolean place' => [[['place' => true, 'points' => 7]]];
        yield 'null place' => [[['place' => null, 'points' => 7]]];
        yield 'non-array row' => [[7]];
        yield 'null row' => [[null]];
        yield 'empty row' => [[[]]];
        yield 'non-list numeric keys' => [[1 => ['place' => 1, 'points' => 7]]];
        yield 'non-list string keys' => [['first' => ['place' => 1, 'points' => 7]]];
    }

    public function testSchemeIsNotChangedByInputOrExportMutations(): void
    {
        $rows = [['place' => 1, 'points' => 7]];
        $scheme = PointsScheme::fromArray($rows);
        $rows[0]['points'] = 99;
        $export = $scheme->toArray();
        $export[0]['points'] = 42;

        self::assertSame(7, $scheme->pointsForPlace(1));
        self::assertSame([['place' => 1, 'points' => 7]], $scheme->toArray());
    }

    public function testPointsForPlace(): void
    {
        $rows = [['place' => 1, 'points' => 7], ['place' => 2, 'points' => 6]];
        $scheme = PointsScheme::fromArray($rows);

        self::assertSame(7, $scheme->pointsForPlace(1));
        self::assertSame(6, $scheme->pointsForPlace(2));
        self::assertSame(0, $scheme->pointsForPlace(3));
        self::assertSame($rows, $scheme->toArray());
    }
}
