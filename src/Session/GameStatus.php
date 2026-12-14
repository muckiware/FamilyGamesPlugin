<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Session;

enum GameStatus: string
{
    case PLANNED = 'planned';
    case RUNNING = 'running';
    case PLAYED = 'played';
}
