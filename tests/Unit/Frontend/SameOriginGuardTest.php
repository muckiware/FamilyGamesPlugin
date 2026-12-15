<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Tests\Unit\Frontend;

use FamilyGamesPlugin\Frontend\SameOriginGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

class SameOriginGuardTest extends TestCase
{
    /** @param array<string, string> $headers */
    protected function request(string $uri, array $headers = []): Request
    {
        $request = Request::create($uri, 'POST');
        foreach ($headers as $name => $value) {
            $request->headers->set($name, $value);
        }

        return $request;
    }

    public function testMatchingOriginIsAccepted(): void
    {
        self::assertTrue((new SameOriginGuard())->isSameOrigin(
            $this->request('https://games.example/familygames', ['Origin' => 'https://games.example']),
        ));
    }

    public function testForeignOriginIsRejected(): void
    {
        self::assertFalse((new SameOriginGuard())->isSameOrigin(
            $this->request('https://games.example/familygames', ['Origin' => 'https://evil.example']),
        ));
    }

    public function testMatchingRefererWithoutOriginIsAccepted(): void
    {
        self::assertTrue((new SameOriginGuard())->isSameOrigin(
            $this->request('https://games.example/familygames', ['Referer' => 'https://games.example/familygames/session/x?a=1#f']),
        ));
    }

    public function testNeitherHeaderIsRejected(): void
    {
        self::assertFalse((new SameOriginGuard())->isSameOrigin($this->request('https://games.example/familygames')));
    }

    /** @return iterable<string, array{string, array<string, string>, bool}> */
    public static function cases(): iterable
    {
        yield 'origin trailing slash' => ['https://games.example/x', ['Origin' => 'https://games.example/'], true];
        yield 'host case-insensitive' => ['https://games.example/x', ['Origin' => 'https://GAMES.Example'], true];
        yield 'explicit 443 equals implicit' => ['https://games.example/x', ['Origin' => 'https://games.example:443'], true];
        yield 'request explicit 443' => ['https://games.example:443/x', ['Origin' => 'https://games.example'], true];
        yield 'explicit 80 on http' => ['http://games.example/x', ['Origin' => 'http://games.example:80'], true];
        yield 'non-default port match' => ['https://games.example:8443/x', ['Origin' => 'https://games.example:8443'], true];
        yield 'non-default port mismatch' => ['https://games.example:8443/x', ['Origin' => 'https://games.example'], false];
        yield 'port on origin only' => ['https://games.example/x', ['Origin' => 'https://games.example:8443'], false];
        yield 'http origin on https request' => ['https://games.example/x', ['Origin' => 'http://games.example'], false];
        yield 'https origin on http request' => ['http://games.example/x', ['Origin' => 'https://games.example'], false];
        yield 'http referer on https request' => ['https://games.example/x', ['Referer' => 'http://games.example/x'], false];
        yield 'referer foreign port' => ['https://games.example/x', ['Referer' => 'https://games.example:444/x'], false];
        yield 'null origin' => ['https://games.example/x', ['Origin' => 'null'], false];
        yield 'null origin no referer fallback' => ['https://games.example/x', ['Origin' => 'null', 'Referer' => 'https://games.example/x'], false];
        yield 'foreign origin no referer fallback' => ['https://games.example/x', ['Origin' => 'https://evil.example', 'Referer' => 'https://games.example/x'], false];
        yield 'empty origin no fallback' => ['https://games.example/x', ['Origin' => '', 'Referer' => 'https://games.example/x'], false];
        yield 'origin with path' => ['https://games.example/x', ['Origin' => 'https://games.example/x'], false];
        yield 'origin with query' => ['https://games.example/x', ['Origin' => 'https://games.example?a=1'], false];
        yield 'origin with fragment' => ['https://games.example/x', ['Origin' => 'https://games.example#f'], false];
        yield 'origin with userinfo' => ['https://games.example/x', ['Origin' => 'https://user@games.example'], false];
        yield 'referer with userinfo' => ['https://games.example/x', ['Referer' => 'https://u:p@games.example/x'], false];
        yield 'multiple origins' => ['https://games.example/x', ['Origin' => 'https://games.example https://games.example'], false];
        yield 'comma origins' => ['https://games.example/x', ['Origin' => 'https://games.example,https://evil.example'], false];
        yield 'other scheme' => ['https://games.example/x', ['Origin' => 'ftp://games.example'], false];
        yield 'relative referer' => ['https://games.example/x', ['Referer' => '/familygames'], false];
        yield 'scheme-relative referer' => ['https://games.example/x', ['Referer' => '//games.example/x'], false];
        yield 'malformed origin' => ['https://games.example/x', ['Origin' => 'https://'], false];
        yield 'malformed port' => ['https://games.example/x', ['Origin' => 'https://games.example:abc'], false];
        yield 'suffix host' => ['https://games.example/x', ['Origin' => 'https://games.example.evil.example'], false];
        yield 'prefix host' => ['https://games.example/x', ['Origin' => 'https://evilgames.example'], false];
        yield 'javascript referer' => ['https://games.example/x', ['Referer' => 'javascript://games.example/x'], false];
        yield 'whitespace origin' => ['https://games.example/x', ['Origin' => ' https://games.example'], false];
    }

    /** @param array<string, string> $headers */
    #[DataProvider('cases')]
    public function testOriginTuple(string $uri, array $headers, bool $expected): void
    {
        self::assertSame($expected, (new SameOriginGuard())->isSameOrigin($this->request($uri, $headers)));
    }
}
