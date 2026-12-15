<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Frontend;

use Symfony\Component\HttpFoundation\Request;

/**
 * CSRF protection for the login-free frontend: a POST is accepted only when its Origin (or, if no Origin
 * header is sent at all, its absolute Referer) has exactly the request's (scheme, host, effective port).
 * A present but invalid/null/foreign Origin never falls back to the Referer. The request side relies on
 * Symfony's trusted proxy configuration; nothing is broadened here.
 */
class SameOriginGuard
{
    /** scheme://host[:port] followed by nothing, or by a path/query/fragment (captured in group 4) */
    protected const URL_PATTERN = '~^(https?)://([a-z0-9.\-]+|\[[0-9a-f:.]+\])(?::([0-9]{1,5}))?([/?#].*)?$~iD';

    protected const DEFAULT_PORTS = ['http' => 80, 'https' => 443];

    public function isSameOrigin(Request $request): bool
    {
        $expected = $this->requestTuple($request);
        if ($expected === null) {
            return false;
        }

        if ($request->headers->has('origin')) {
            $origins = $request->headers->all('origin');
            if (count($origins) !== 1) {
                return false;
            }

            return $this->parse((string) $origins[0], true) === $expected;
        }

        $referers = $request->headers->all('referer');
        if (count($referers) !== 1) {
            return false;
        }

        return $this->parse((string) $referers[0], false) === $expected;
    }

    /** @return array{string, string, int}|null */
    protected function requestTuple(Request $request): ?array
    {
        $scheme = strtolower($request->getScheme());
        if (!isset(self::DEFAULT_PORTS[$scheme])) {
            return null;
        }
        $port = $request->getPort();
        $port = $port === null || $port === '' ? self::DEFAULT_PORTS[$scheme] : (int) $port;

        return [$scheme, strtolower($request->getHost()), $port];
    }

    /** @return array{string, string, int}|null normalized (scheme, host, effective port) */
    protected function parse(string $url, bool $originOnly): ?array
    {
        if (preg_match(self::URL_PATTERN, $url, $matches) !== 1) {
            return null;
        }
        $rest = $matches[4] ?? '';
        if ($originOnly && $rest !== '' && $rest !== '/') {
            return null;
        }
        if (!$originOnly && preg_match('~\s~', $rest) === 1) {
            return null;
        }
        $scheme = strtolower($matches[1]);
        $port = ($matches[3] ?? '') === '' ? self::DEFAULT_PORTS[$scheme] : (int) $matches[3];
        if ($port < 1 || $port > 65535) {
            return null;
        }

        return [$scheme, strtolower($matches[2]), $port];
    }
}
