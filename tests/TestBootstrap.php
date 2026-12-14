<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */

use Symfony\Component\Dotenv\Dotenv;

// tests/ → plugin-root → static-plugins → custom → project root
$projectRoot = $_SERVER['PROJECT_ROOT'] ?? dirname(__DIR__, 4);

$loader = require $projectRoot . '/vendor/autoload.php';

if (file_exists($projectRoot . '/.env')) {
    (new Dotenv())->usePutenv()->load($projectRoot . '/.env');
}

$loader->addPsr4('FamilyGamesPlugin\\', __DIR__ . '/../src/');
$loader->addPsr4('FamilyGamesPlugin\\Tests\\', __DIR__);
