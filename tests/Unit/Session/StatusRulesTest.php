<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Tests\Unit\Session;

use FamilyGamesPlugin\Session\GameStatus;
use FamilyGamesPlugin\Session\StatusRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StatusRulesTest extends TestCase
{
    public function testRunningTransitions(): void
    {
        self::assertTrue(StatusRules::canMarkRunning(GameStatus::PLANNED));
        self::assertFalse(StatusRules::canMarkRunning(GameStatus::RUNNING));
        self::assertFalse(StatusRules::canMarkRunning(GameStatus::PLAYED));
        self::assertTrue(StatusRules::canUnmarkRunning(GameStatus::RUNNING));
        self::assertFalse(StatusRules::canUnmarkRunning(GameStatus::PLANNED));
        self::assertFalse(StatusRules::canUnmarkRunning(GameStatus::PLAYED));
    }

    #[DataProvider('saveTransitions')]
    public function testStatusAfterSave(GameStatus $current, int $resultCount, GameStatus $expected): void
    {
        self::assertSame($expected, StatusRules::statusAfterSave($current, $resultCount));
    }

    /** @return iterable<string, array{GameStatus, int, GameStatus}> */
    public static function saveTransitions(): iterable
    {
        yield 'planned with no results' => [GameStatus::PLANNED, 0, GameStatus::PLANNED];
        yield 'running with no results' => [GameStatus::RUNNING, 0, GameStatus::RUNNING];
        yield 'played with no results' => [GameStatus::PLAYED, 0, GameStatus::PLANNED];
        yield 'planned with one result' => [GameStatus::PLANNED, 1, GameStatus::PLAYED];
        yield 'running with one result' => [GameStatus::RUNNING, 1, GameStatus::PLAYED];
        yield 'played with one result' => [GameStatus::PLAYED, 1, GameStatus::PLAYED];
        yield 'planned with multiple results' => [GameStatus::PLANNED, 3, GameStatus::PLAYED];
        yield 'running with multiple results' => [GameStatus::RUNNING, 3, GameStatus::PLAYED];
        yield 'played with multiple results' => [GameStatus::PLAYED, 3, GameStatus::PLAYED];
    }

    public function testStatusValuesMatchStoredValues(): void
    {
        self::assertSame('planned', GameStatus::PLANNED->value);
        self::assertSame('running', GameStatus::RUNNING->value);
        self::assertSame('played', GameStatus::PLAYED->value);
    }
}
