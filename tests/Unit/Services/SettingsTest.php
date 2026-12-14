<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Tests\Unit\Services;

use FamilyGamesPlugin\Core\ConfigPath;
use FamilyGamesPlugin\Services\Settings;
use FamilyGamesPlugin\Services\SettingsInterface;
use PHPUnit\Framework\TestCase;
use Shopware\Core\System\SystemConfig\SystemConfigService;

class SettingsTest extends TestCase
{
    public function testImplementsInterface(): void
    {
        $config = $this->createMock(SystemConfigService::class);

        self::assertInstanceOf(SettingsInterface::class, new Settings($config));
    }

    public function testIsActiveReturnsTrueWhenEnabled(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')
            ->willReturnMap([[ConfigPath::CONFIG_PATH_ACTIVE->value, null, true]]);

        self::assertTrue((new Settings($config))->isActive());
    }

    public function testIsActiveReturnsFalseByDefault(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturn(false);

        self::assertFalse((new Settings($config))->isActive());
    }
}
