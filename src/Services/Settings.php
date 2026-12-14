<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Services;

use FamilyGamesPlugin\Core\ConfigPath;
use Shopware\Core\System\SystemConfig\SystemConfigService;

class Settings implements SettingsInterface
{
    public function __construct(
        protected readonly SystemConfigService $systemConfigService,
    ) {}

    public function isActive(?string $salesChannelId = null): bool
    {
        return $this->systemConfigService->getBool(
            ConfigPath::CONFIG_PATH_ACTIVE->value,
            $salesChannelId,
        );
    }
}
