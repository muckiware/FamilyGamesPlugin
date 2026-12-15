<?php declare(strict_types=1);
/**
 * @category Shopware Plugin
 * @package FamilyGamesPlugin
 * @copyright Copyright (c) 2026 by Muckiware
 * @license MIT
 * @author Muckiware
 */
namespace FamilyGamesPlugin\Tests\Unit\Frontend;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

class PodiumTemplateTest extends TestCase
{
    public function testBothTablesHighlightActualRanksIncludingTiesAndZeroPoints(): void
    {
        $loader = new FilesystemLoader();
        $loader->addPath(dirname(__DIR__, 3) . '/src/Resources/views', 'FamilyGamesPlugin');
        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addFunction(new TwigFunction('asset', static fn (string $path, string $package): string => '/' . $path));
        $twig->addFunction(new TwigFunction('path', static fn (string $route): string => '/familygames'));
        $rows = [];
        foreach ([1, 2, 2, 3, 4] as $rank) {
            $rows[] = ['rank' => $rank, 'points' => 0, 'displayName' => 'Player', 'mediaUrl' => null, 'gamesPlayed' => 0];
        }
        foreach (['ranking', 'session'] as $page) {
            $html = $twig->render('@FamilyGamesPlugin/familygames/' . $page . '.html.twig', [
                'standings' => $rows, 'session' => ['title' => 'Test', 'startDate' => '2026-12-15'],
                'games' => [], 'selectablePlayers' => [],
            ]);
            self::assertSame(1, substr_count($html, '<tr class="fg-rank-1">'), $page);
            self::assertSame(2, substr_count($html, '<tr class="fg-rank-2">'), $page);
            self::assertSame(1, substr_count($html, '<tr class="fg-rank-3">'), $page);
            self::assertStringNotContainsString('<tr class="fg-rank-4">', $html);
            self::assertStringContainsString('--fg-medal: #D4AF37', $html);
            self::assertStringContainsString('--fg-medal: #C0C0C0', $html);
            self::assertStringContainsString('--fg-medal: #CD7F32', $html);
        }
    }
}
