<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */

$loader = require dirname(__DIR__, 4) . '/vendor/autoload.php';
$loader->addPsr4('FamilyGamesPlugin\\', dirname(__DIR__) . '/src/');
$loader->addPsr4('FamilyGamesPlugin\\Tests\\', __DIR__);

return $loader;
