<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by muckiware
 * @author     muckiware
 */
namespace FamilyGamesPlugin\Setup;

use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Framework\Plugin\Context\UpdateContext;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class Setup
{
    public function __construct(private readonly ContainerInterface $container) {}

    public function install(InstallContext $context): void
    {
        (new CustomFieldInstaller($this->container))->sync($context->getContext());
    }

    public function update(UpdateContext $context): void
    {
        (new CustomFieldInstaller($this->container))->sync($context->getContext());
    }

    public function uninstall(UninstallContext $context): void
    {
        (new CustomFieldInstaller($this->container))->remove($context->getContext());
    }
}
