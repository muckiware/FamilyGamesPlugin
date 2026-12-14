<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by muckiware
 * @author     muckiware
 */
namespace FamilyGamesPlugin\Services;

interface SettingsInterface
{
    public function isActive(?string $salesChannelId = null): bool;
}
