<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */

/*
 * Test-only child process for ConcurrentSaveTest: boots its own kernel (own DB connection) and saves
 * "B" = [first => 1, second => 2]. Prints LOCKING (via the service subclass), then DONE or ERROR.
 * Optional 5th argument "short-lock-timeout" sets innodb_lock_wait_timeout = 1 for the counter-probe.
 */

use Doctrine\DBAL\Connection;
use FamilyGamesPlugin\Scoring\PlacementNormalizer;
use FamilyGamesPlugin\Scoring\ResultCalculator;
use FamilyGamesPlugin\Tests\Concurrency\Helper\LockMarkingSessionGameService;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Plugin\KernelPluginLoader\DbalKernelPluginLoader;
use Shopware\Core\Kernel;

$loader = require dirname(__DIR__, 2) . '/IntegrationTestBootstrap.php';
[, $sessionId, $sessionGameId, $firstPlayerId, $secondPlayerId] = $argv;

$kernel = KernelFactory::create(
    environment: 'dev', debug: true, classLoader: $loader,
    pluginLoader: new DbalKernelPluginLoader($loader, null, Kernel::getConnection()),
);
$kernel->boot();
try {
    $container = $kernel->getContainer();
    $connection = $container->get(Connection::class);
    if (($argv[5] ?? '') === 'short-lock-timeout') {
        // Counter-probe mode: the save must fail with a lock wait timeout while another connection holds the lock.
        $connection->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');
    }
    $service = new LockMarkingSessionGameService(
        $connection,
        $container->get('mucki_fg_session_game.repository'),
        $container->get('mucki_fg_result.repository'),
        new ResultCalculator(new PlacementNormalizer()),
    );
    $service->saveResult($sessionId, $sessionGameId, [$firstPlayerId => 1, $secondPlayerId => 2], Context::createCLIContext());
    fwrite(\STDOUT, "DONE\n");
} catch (\Throwable $exception) {
    fwrite(\STDOUT, 'ERROR ' . $exception::class . ': ' . $exception->getMessage() . "\n");
} finally {
    $kernel->shutdown();
}
