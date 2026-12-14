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
use PHPUnit\Framework\TestCase;

class PlacementNormalizerTest extends TestCase
{
    public function testDenseTieInputIsNormalized(): void
    {
        self::assertSame(
            ['a' => 1, 'b' => 1, 'c' => 3],
            (new PlacementNormalizer())->normalize(['a' => 1, 'b' => 1, 'c' => 2]),
        );
    }

    public function testGapsAreClosed(): void
    {
        self::assertSame(
            ['a' => 1, 'b' => 2],
            (new PlacementNormalizer())->normalize(['a' => 1, 'b' => 3]),
        );
    }

    public function testEmptyInput(): void
    {
        self::assertSame([], (new PlacementNormalizer())->normalize([]));
    }

    public function testAllPlayersCanShareFirstPlace(): void
    {
        self::assertSame(
            ['a' => 1, 'b' => 1, 'c' => 1],
            (new PlacementNormalizer())->normalize(['a' => 3, 'b' => 3, 'c' => 3]),
        );
    }

    public function testInputOrderAndPlayerIdsArePreserved(): void
    {
        $places = ['z' => 4, 'b' => 1, 'a' => 1, 'c' => 2];

        self::assertSame(
            ['z' => 4, 'b' => 1, 'a' => 1, 'c' => 3],
            (new PlacementNormalizer())->normalize($places),
        );
        self::assertSame(['z' => 4, 'b' => 1, 'a' => 1, 'c' => 2], $places);
    }

    public function testTieSkipsNextPlace(): void
    {
        self::assertSame(
            ['a' => 1, 'b' => 2, 'c' => 2, 'd' => 4],
            (new PlacementNormalizer())->normalize(['a' => 1, 'b' => 2, 'c' => 2, 'd' => 3]),
        );
    }
}
