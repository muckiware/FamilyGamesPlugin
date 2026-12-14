<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin;

use FamilyGamesPlugin\Setup\Setup;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\ActivateContext;
use Shopware\Core\Framework\Plugin\Context\DeactivateContext;
use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Framework\Plugin\Context\UpdateContext;

class FamilyGamesPlugin extends Plugin
{
    public function install(InstallContext $installContext): void
    {
        parent::install($installContext);
        (new Setup($this->container))->install($installContext);
    }

    public function uninstall(UninstallContext $uninstallContext): void
    {
        parent::uninstall($uninstallContext);
        if ($uninstallContext->keepUserData()) {
            return;
        }
        (new Setup($this->container))->uninstall($uninstallContext);
    }

    public function activate(ActivateContext $activateContext): void {}

    public function deactivate(DeactivateContext $deactivateContext): void {}

    public function update(UpdateContext $updateContext): void
    {
        (new Setup($this->container))->update($updateContext);
    }

    public function postInstall(InstallContext $installContext): void {}

    public function postUpdate(UpdateContext $updateContext): void {}
}
