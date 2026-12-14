<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by muckiware
 * @author     muckiware
 */

use Symfony\Component\Dotenv\Dotenv;

// bin/ → plugin-root → static-plugins → custom → project root
$projectRoot = $_SERVER['PROJECT_ROOT'] ?? dirname(__DIR__, 4);

require_once $projectRoot . '/vendor/autoload.php';

if (file_exists($projectRoot . '/.env')) {
    (new Dotenv())->usePutenv()->load($projectRoot . '/.env');
}
