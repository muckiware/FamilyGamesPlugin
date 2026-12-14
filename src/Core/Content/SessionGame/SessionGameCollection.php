<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Core\Content\SessionGame;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/** @extends EntityCollection<SessionGameEntity> */
class SessionGameCollection extends EntityCollection
{
    protected function getExpectedClass(): string { return SessionGameEntity::class; }
}
