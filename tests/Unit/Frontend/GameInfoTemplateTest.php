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

class GameInfoTemplateTest extends TestCase
{
    public function testScoringCanBeToggledAndOnlyPlayedGamesStartCollapsed(): void
    {
        $loader = new FilesystemLoader();
        $loader->addPath(dirname(__DIR__, 3) . '/src/Resources/views', 'FamilyGamesPlugin');
        $twig = new Environment($loader, ['strict_variables' => true]);
        foreach (['planned' => true, 'running' => true, 'played' => false] as $status => $open) {
            $html = $twig->render('@FamilyGamesPlugin/familygames/game-info.html.twig', ['game' => [
                'status' => $status, 'description' => 'Regeln bleiben sichtbar',
                'pointsScheme' => [['place' => 1, 'points' => 7]],
            ]]);
            self::assertSame(1, preg_match('/<details class="fg-game-scoring"([^>]*)>/', $html, $matches), $status);
            self::assertSame($open, str_contains($matches[1], 'open'), $status);
            self::assertStringContainsString('<summary>', $html);
            self::assertStringContainsString('Punkteschema', $html);
            self::assertStringContainsString('anzeigen', $html);
            self::assertStringContainsString('ausblenden', $html);
            self::assertStringContainsString('1. Platz: <strong>7 Punkte</strong>', $html);
            self::assertLessThan(strpos($html, '<details'), strpos($html, 'Regeln bleiben sichtbar'));
        }
    }
}
