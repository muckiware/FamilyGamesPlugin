<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Session;

use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Normalizes externally supplied hex ids. Shopware's hex2bin based conversion accepts odd lengths
 * (e.g. 30 hex chars), which would silently match truncated BINARY(16) values, so ids are validated
 * strictly before they reach SQL.
 */
class IdNormalizer
{
    /** Lowercase 32-char hex id, or null when the input is not a valid id. */
    public static function normalize(string $id): ?string
    {
        $normalized = strtolower($id);

        return Uuid::isValid($normalized) ? $normalized : null;
    }

    public static function toBytes(string $normalizedId): string
    {
        return Uuid::fromHexToBytes($normalizedId);
    }
}
