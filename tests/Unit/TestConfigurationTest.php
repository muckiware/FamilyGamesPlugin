<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Tests\Unit;

use PHPUnit\Framework\TestCase;

class TestConfigurationTest extends TestCase
{
    public function testDefaultSuiteExcludesCommittedFixtureConcurrencyTests(): void
    {
        $configuration = simplexml_load_file(dirname(__DIR__, 2) . '/phpunit.xml');
        self::assertNotFalse($configuration);
        $excludes = array_map(static fn (\SimpleXMLElement $element): string => (string) $element, $configuration->xpath('//testsuite/exclude'));
        self::assertContains('tests/Concurrency', $excludes);
    }

    public function testDefaultSuiteExcludesRealHttpTests(): void
    {
        $configuration = simplexml_load_file(dirname(__DIR__, 2) . '/phpunit.xml');
        self::assertNotFalse($configuration);
        $excludes = array_map(static fn (\SimpleXMLElement $element): string => (string) $element, $configuration->xpath('//testsuite/exclude'));
        self::assertContains('tests/Http', $excludes);
    }

    public function testDefaultSuiteExcludesDatabaseIntegrationTests(): void
    {
        $configuration = simplexml_load_file(dirname(__DIR__, 2) . '/phpunit.xml');
        self::assertNotFalse($configuration);
        $excludes = array_map(static fn (\SimpleXMLElement $element): string => (string) $element, $configuration->xpath('//testsuite/exclude'));
        self::assertContains('tests/Integration', $excludes);
    }
}
