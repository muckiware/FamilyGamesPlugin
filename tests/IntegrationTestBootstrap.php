<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */

use Symfony\Component\Dotenv\Dotenv;

$loader = require __DIR__ . '/UnitTestBootstrap.php';
(new Dotenv())->usePutenv()->bootEnv(dirname(__DIR__, 4) . '/.env');

return $loader;
