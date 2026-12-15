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

class PlayerNameTemplateTest extends TestCase
{
    public function testPhotoTakesPriorityAndMissingPhotosUseGenderOrNeutralPlaceholder(): void
    {
        $loader = new FilesystemLoader();
        $loader->addPath(dirname(__DIR__, 3) . '/src/Resources/views', 'FamilyGamesPlugin');
        self::assertTrue($loader->exists('@FamilyGamesPlugin/familygames/player-name.html.twig'), 'Shared player name/avatar template must exist');
        $twig = new Environment($loader, ['strict_variables' => true]);
        foreach (['male', 'female', 'diverse', null] as $gender) {
            $player = ['displayName' => 'Anna <script>', 'gender' => $gender, 'mediaUrl' => null];
            $html = $twig->render('@FamilyGamesPlugin/familygames/player-name.html.twig', ['player' => $player]);
            $variant = in_array($gender, ['male', 'female'], true) ? $gender : 'neutral';
            self::assertStringContainsString('data-avatar="' . $variant . '"', $html);
            self::assertStringContainsString('Anna &lt;script&gt;', $html);
            self::assertStringNotContainsString('<img', $html);
            self::assertLessThan(strpos($html, 'Anna &lt;script&gt;'), strpos($html, 'data-avatar='));
            $player['mediaUrl'] = '/media/avatar.png';
            $html = $twig->render('@FamilyGamesPlugin/familygames/player-name.html.twig', ['player' => $player]);
            self::assertStringContainsString('class="fg-avatar" src="/media/avatar.png"', $html);
            self::assertStringNotContainsString('data-avatar=', $html);
            self::assertStringContainsString('alt=""', $html);
        }
    }
}
