<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Tests\Http;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Plugin\KernelPluginLoader\DbalKernelPluginLoader;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Kernel;

/**
 * Real HTTP smoke tests against the local DDEV site. Opt-in (FAMILY_GAMES_HTTP_TEST=1) and DDEV only.
 * Fixtures are COMMITTED (the web server uses its own connection), labelled "FG Task6 HTTP", and exactly
 * the random ids created here are deleted afterwards. TLS verification is disabled only for this local
 * DDEV test client.
 */
class FrontendHttpTest extends TestCase
{
    protected const LABEL = 'FG Task6 HTTP';
    protected const BASE_URL = 'https://muckidirve.ddev.site';
    protected const XSS = '<script>alert("fg")</script>';
    protected const ASSETS = [
        'logo-wide.svg' => 'image/svg+xml', 'concept-b-podium-256.png' => 'image/png',
        'favicon.svg' => 'image/svg+xml', 'favicon-32.png' => 'image/png',
        'apple-touch-icon-180.png' => 'image/png', 'podium-banner.png' => 'image/png',
    ];

    protected static Kernel $kernel;
    protected Connection $connection;
    protected Context $context;
    /** @var array<string, string> */
    protected array $ids = [];

    public static function setUpBeforeClass(): void
    {
        if (!self::enabled()) {
            return;
        }
        $loader = require dirname(__DIR__, 5) . '/vendor/autoload.php';
        self::$kernel = KernelFactory::create(
            environment: 'dev', debug: true, classLoader: $loader,
            pluginLoader: new DbalKernelPluginLoader($loader, null, Kernel::getConnection()),
        );
        self::$kernel->boot();
    }

    public static function tearDownAfterClass(): void
    {
        if (isset(self::$kernel)) {
            self::$kernel->shutdown();
        }
    }

    protected static function enabled(): bool
    {
        return getenv('FAMILY_GAMES_HTTP_TEST') === '1' && getenv('IS_DDEV_PROJECT') === 'true';
    }

    protected function setUp(): void
    {
        if (!self::enabled()) {
            self::markTestSkipped('Opt-in: run inside DDEV with FAMILY_GAMES_HTTP_TEST=1.');
        }
        $this->connection = self::$kernel->getContainer()->get(Connection::class);
        self::assertFalse($this->connection->isTransactionActive(), 'fixtures must be committed');
        $this->context = Context::createCLIContext();
        foreach (['anna', 'ben', 'carl', 'game', 'session', 'round'] as $name) {
            $this->ids[$name] = Uuid::randomHex();
        }
        $this->repository('player')->create([
            ['id' => $this->ids['anna'], 'firstName' => 'Anna', 'lastName' => self::LABEL],
            ['id' => $this->ids['ben'], 'firstName' => 'Ben', 'lastName' => self::LABEL],
            ['id' => $this->ids['carl'], 'firstName' => 'Carl', 'lastName' => self::LABEL],
        ], $this->context);
        $this->repository('game')->create([['id' => $this->ids['game'], 'name' => self::LABEL, 'pointsScheme' => [
            ['place' => 1, 'points' => 7], ['place' => 2, 'points' => 6],
        ]]], $this->context);
        // The DAL strips tags on write; store the raw payload on the owned rows to test template escaping.
        $this->connection->executeStatement(
            'UPDATE mucki_fg_player SET nickname = :xss WHERE id = :id',
            ['xss' => self::XSS, 'id' => Uuid::fromHexToBytes($this->ids['ben'])],
        );
        $this->connection->executeStatement(
            'UPDATE mucki_fg_game SET name = :name WHERE id = :id',
            ['name' => self::LABEL . ' ' . self::XSS, 'id' => Uuid::fromHexToBytes($this->ids['game'])],
        );
        $this->repository('session')->create([[
            'id' => $this->ids['session'], 'startDate' => '2026-12-15', 'title' => self::LABEL,
            'players' => [['id' => $this->ids['anna']], ['id' => $this->ids['ben']]],
            'sessionGames' => [['id' => $this->ids['round'], 'gameId' => $this->ids['game'], 'position' => 1]],
        ]], $this->context);
    }

    protected function tearDown(): void
    {
        if ($this->ids === []) {
            return;
        }
        // Session delete cascades only its own mappings, session games and results (all owned).
        $this->repository('session')->delete([['id' => $this->ids['session']]], $this->context);
        $this->repository('player')->delete(
            [['id' => $this->ids['anna']], ['id' => $this->ids['ben']], ['id' => $this->ids['carl']]],
            $this->context,
        );
        $this->repository('game')->delete([['id' => $this->ids['game']]], $this->context);
        $remaining = (int) $this->connection->fetchOne(
            'SELECT (SELECT COUNT(*) FROM mucki_fg_player WHERE id IN (:a, :b, :c))
                  + (SELECT COUNT(*) FROM mucki_fg_game WHERE id = :g)
                  + (SELECT COUNT(*) FROM mucki_fg_session WHERE id = :s)
                  + (SELECT COUNT(*) FROM mucki_fg_session_player WHERE session_id = :s)
                  + (SELECT COUNT(*) FROM mucki_fg_session_game WHERE id = :r)
                  + (SELECT COUNT(*) FROM mucki_fg_result WHERE session_game_id = :r)',
            array_map(static fn (string $id): string => Uuid::fromHexToBytes($id), [
                'a' => $this->ids['anna'], 'b' => $this->ids['ben'], 'c' => $this->ids['carl'],
                'g' => $this->ids['game'], 's' => $this->ids['session'], 'r' => $this->ids['round'],
            ]),
        );
        $this->ids = [];
        self::assertSame(0, $remaining, 'owned HTTP fixtures must be removed');
    }

    public function testGetPagesAssetsBrandingEscapingAndClosedApi(): void
    {
        $pages = ['/familygames', '/familygames/ranking', $this->sessionPath(), $this->resultPath()];
        foreach ($pages as $path) {
            [$status, $headers, $body] = $this->request('GET', $path);
            self::assertSame(200, $status, $path);
            self::assertStringContainsString('text/html', $headers['content-type'] ?? '', $path);
            self::assertStringNotContainsStringIgnoringCase('<script', $body, $path . ' must not contain scripts');
            self::assertStringContainsString('/bundles/familygamesplugin/img/favicon.svg', $body);
            self::assertStringContainsString('/bundles/familygamesplugin/img/favicon-32.png', $body);
            self::assertStringContainsString('rel="apple-touch-icon"', $body);
            self::assertStringContainsString('<meta name="apple-mobile-web-app-title" content="Family Games">', $body);
            self::assertStringContainsString('/bundles/familygamesplugin/img/concept-b-podium-256.png', $body);
            self::assertStringNotContainsString('/bundles/familygamesplugin/img/logo-wide.svg', $body);
            self::assertStringContainsString('--fg-brand-1: #305880', $body);
            self::assertStringContainsString('<span class="fg-wordmark"><span>Family</span><span>Games</span></span>', $body);
            self::assertStringContainsString('<meta name="theme-color" content="#305880">', $body);
        }
        self::assertStringContainsString('/bundles/familygamesplugin/img/podium-banner.png', $this->request('GET', '/familygames/ranking')[2]);

        $session = $this->request('GET', $this->sessionPath())[2];
        self::assertStringContainsString('&lt;script&gt;alert(&quot;fg&quot;)&lt;/script&gt;', $session);
        self::assertStringContainsString('Spieler hinzufügen', $session);
        self::assertStringContainsString('Carl', $session);
        $result = $this->request('GET', $this->resultPath())[2];
        self::assertStringContainsString('<span class="fg-person-name">&lt;script&gt;alert(&quot;fg&quot;)&lt;/script&gt;</span>', $result);
        self::assertStringContainsString(self::LABEL . ' &lt;script&gt;', $result);
        self::assertStringContainsString('name="places[' . $this->ids['anna'] . ']"', $result);
        self::assertStringContainsString('hat nicht mitgespielt', $result);

        foreach (self::ASSETS as $file => $type) {
            [$status, $headers] = $this->request('GET', '/bundles/familygamesplugin/img/' . $file);
            self::assertSame(200, $status, $file);
            self::assertStringContainsString($type, $headers['content-type'] ?? '', $file);
        }
        self::assertSame(401, $this->request('GET', '/api/_info/version')[0]);
    }

    public function testGameDescriptionAndPointsAreVisibleOnSessionAndResultPages(): void
    {
        $this->connection->executeStatement(
            'UPDATE mucki_fg_game SET description = :description WHERE id = :id',
            ['description' => "Beschreibung <script>alert(1)</script>\nZweite Zeile", 'id' => Uuid::fromHexToBytes($this->ids['game'])],
        );
        foreach ([$this->sessionPath(), $this->resultPath()] as $path) {
            [$status, , $body] = $this->request('GET', $path);
            self::assertSame(200, $status);
            self::assertStringContainsString('Beschreibung &lt;script&gt;alert(1)&lt;/script&gt;', $body);
            self::assertStringContainsString('Zweite Zeile', $body);
            self::assertStringNotContainsString('<script>', $body);
            self::assertStringContainsString('1. Platz: <strong>7 Punkte</strong>', $body);
            self::assertStringContainsString('2. Platz: <strong>6 Punkte</strong>', $body);
            self::assertStringContainsString('Weitere Plätze: 0 Punkte.', $body);
        }
    }

    public function testGameInfoHandlesEmptySchemesAndSingularZeroPoints(): void
    {
        $this->repository('game')->update([['id' => $this->ids['game'], 'description' => null, 'pointsScheme' => []]], $this->context);
        foreach ([$this->sessionPath(), $this->resultPath()] as $path) {
            [$status, , $body] = $this->request('GET', $path);
            self::assertSame(200, $status);
            self::assertStringContainsString('Alle Plätze erhalten 0 Punkte.', $body);
            self::assertStringNotContainsString('<p class="fg-game-description">', $body);
            self::assertStringNotContainsString('<ul class="fg-points-scheme"', $body);
        }
        $this->repository('game')->update([['id' => $this->ids['game'], 'pointsScheme' => [
            ['place' => 1, 'points' => 1], ['place' => 2, 'points' => 0],
        ]]], $this->context);
        foreach ([$this->sessionPath(), $this->resultPath()] as $path) {
            [$status, , $body] = $this->request('GET', $path);
            self::assertSame(200, $status);
            self::assertStringContainsString('1. Platz: <strong>1 Punkt</strong>', $body);
            self::assertStringContainsString('2. Platz: <strong>0 Punkte</strong>', $body);
        }
    }

    public function testPlayedGamesShowTheirOwnPlacementsAndStoredPoints(): void
    {
        self::assertStringNotContainsString('<table class="fg-table fg-game-results">', $this->request('GET', $this->sessionPath())[2]);
        [$status] = $this->request('POST', $this->resultPath(), [
            'places' => [$this->ids['anna'] => '2', $this->ids['ben'] => '1'],
        ], ['Origin: ' . self::BASE_URL]);
        self::assertSame(303, $status);
        // Current rules may change, but this table must show the saved snapshot (7/6), not 99/98.
        $this->repository('game')->update([['id' => $this->ids['game'], 'pointsScheme' => [
            ['place' => 1, 'points' => 99], ['place' => 2, 'points' => 98],
        ]]], $this->context);
        [$status, , $body] = $this->request('GET', $this->sessionPath());
        self::assertSame(200, $status);
        self::assertSame(1, preg_match('~<table class="fg-table fg-game-results">(.*?)</table>~s', $body, $table));
        self::assertStringContainsString('Platzierung', $table[1]);
        self::assertSame(2, preg_match_all('~<tr class="fg-rank-[12]">(.*?)</tr>~s', $table[1], $rows));
        self::assertStringContainsString('fg-rank">1</span>', $rows[1][0]);
        self::assertStringContainsString('&lt;script&gt;alert(&quot;fg&quot;)&lt;/script&gt;', $rows[1][0]);
        self::assertStringContainsString('>7</td>', $rows[1][0]);
        self::assertStringContainsString('fg-rank">2</span>', $rows[1][1]);
        self::assertStringContainsString('Anna', $rows[1][1]);
        self::assertStringContainsString('>6</td>', $rows[1][1]);
        self::assertStringNotContainsString('Carl', $table[1]);
        self::assertStringNotContainsString('<script>', $table[1]);
        // Equal placements must both remain rank 1, not be renumbered by row order.
        [$status] = $this->request('POST', $this->resultPath(), [
            'places' => [$this->ids['anna'] => '1', $this->ids['ben'] => '1'],
        ], ['Origin: ' . self::BASE_URL]);
        self::assertSame(303, $status);
        $body = $this->request('GET', $this->sessionPath())[2];
        self::assertSame(1, preg_match('~<table class="fg-table fg-game-results">(.*?)</table>~s', $body, $table));
        self::assertSame(2, substr_count($table[1], '<tr class="fg-rank-1">'));
    }

    public function testPlayerAvatarsFollowMasterDataInAllFrontendNameViews(): void
    {
        $this->repository('player')->update([
            ['id' => $this->ids['anna'], 'gender' => 'female', 'nickname' => 'AnnaAvatar ' . $this->ids['anna']],
            ['id' => $this->ids['ben'], 'gender' => 'male', 'nickname' => 'BenAvatar ' . $this->ids['ben']],
        ], $this->context);
        [$status] = $this->request('POST', $this->resultPath(), [
            'places' => [$this->ids['anna'] => '1', $this->ids['ben'] => '2'],
        ], ['Origin: ' . self::BASE_URL]);
        self::assertSame(303, $status);
        foreach ([$this->sessionPath(), $this->resultPath(), '/familygames/ranking'] as $path) {
            [$status, , $body] = $this->request('GET', $path);
            self::assertSame(200, $status);
            foreach (['Anna' => 'female', 'Ben' => 'male'] as $name => $gender) {
                $pattern = '~<span class="fg-person">\s*<span[^>]+data-avatar="' . $gender . '"[^>]*>.*?</svg>\s*</span>\s*<span class="fg-person-name">' . $name . 'Avatar ' . $this->ids[strtolower($name)] . '</span>~s';
                self::assertMatchesRegularExpression($pattern, $body, $path . ': ' . $name);
            }
        }
        // Missing and diverse genders must not be inferred from names.
        $this->repository('player')->update([
            ['id' => $this->ids['anna'], 'gender' => null],
            ['id' => $this->ids['ben'], 'gender' => 'diverse'],
        ], $this->context);
        $body = $this->request('GET', $this->resultPath())[2];
        self::assertSame(2, substr_count($body, 'data-avatar="neutral"'));
    }

    public function testUploadedPlayerPhotoIsRenderedInsteadOfPlaceholder(): void
    {
        $mediaId = Uuid::randomHex();
        $container = self::$kernel->getContainer();
        $mediaRepository = $container->get('media.repository');
        $mediaRepository->create([['id' => $mediaId]], $this->context);
        $source = dirname(__DIR__, 2) . '/src/Resources/public/img/concept-b-podium-256.png';
        $temporary = dirname(__DIR__, 2) . '/var/qa/avatar-' . $mediaId . '.png';
        try {
            self::assertTrue(copy($source, $temporary));
            $container->get(\Shopware\Core\Content\Media\File\FileSaver::class)->persistFileToMedia(
                new \Shopware\Core\Content\Media\File\MediaFile($temporary, 'image/png', 'png', (int) filesize($temporary)),
                'fg-avatar-' . $mediaId, $mediaId, $this->context,
            );
            $this->repository('player')->update([['id' => $this->ids['anna'], 'mediaId' => $mediaId, 'gender' => 'female']], $this->context);
            $media = $mediaRepository->search(new \Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria([$mediaId]), $this->context)->first();
            self::assertInstanceOf(\Shopware\Core\Content\Media\MediaEntity::class, $media);
            $url = $media->getUrl();
            self::assertNotEmpty($url);
            [$status] = $this->request('POST', $this->resultPath(), [
                'places' => [$this->ids['anna'] => '1', $this->ids['ben'] => '2'],
            ], ['Origin: ' . self::BASE_URL]);
            self::assertSame(303, $status);
            foreach ([$this->sessionPath(), $this->resultPath(), '/familygames/ranking'] as $path) {
                [$status, , $body] = $this->request('GET', $path);
                self::assertSame(200, $status);
                self::assertStringContainsString('class="fg-avatar" src="' . htmlspecialchars($url, ENT_QUOTES) . '"', $body);
                if ($path !== '/familygames/ranking') {
                    self::assertStringNotContainsString('data-avatar="female"', $body);
                }
            }
            [$status, , $image] = $this->request('GET', (string) parse_url($url, PHP_URL_PATH));
            self::assertSame(200, $status);
            self::assertSame(hash_file('sha256', $source), hash('sha256', $image));
        } finally {
            $this->repository('player')->update([['id' => $this->ids['anna'], 'mediaId' => null]], $this->context);
            $mediaRepository->delete([['id' => $mediaId]], $this->context);
            self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM media WHERE id = :id', ['id' => Uuid::fromHexToBytes($mediaId)]));
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    public function testSameOriginResultSaveStoresPointsAndRedirects(): void
    {
        [$status, $headers] = $this->request('POST', $this->resultPath(), [
            'places' => [$this->ids['anna'] => '1', $this->ids['ben'] => '2', $this->ids['carl'] => ''],
        ], ['Origin: ' . self::BASE_URL]);
        self::assertSame(303, $status);
        self::assertStringEndsWith($this->sessionPath(), $headers['location'] ?? '');
        self::assertSame([[$this->ids['anna'], 1, 7], [$this->ids['ben'], 2, 6]], $this->results());
        self::assertSame('played', $this->gameStatus());

        $session = $this->request('GET', $this->sessionPath())[2];
        self::assertStringContainsString('Gespielt', $session);
        self::assertStringContainsString('Korrigieren', $session);
        self::assertMatchesRegularExpression('~<td class="fg-num">7</td>~', $session);
        self::assertMatchesRegularExpression('~<td class="fg-num">6</td>~', $session);

        $result = $this->request('GET', $this->resultPath())[2];
        self::assertStringContainsString('value="1" checked', $result);

        // Referer-only same origin is accepted as well (no Origin header).
        $status = $this->request('POST', $this->resultPath(), ['places' => [$this->ids['ben'] => '1']], ['Referer: ' . self::BASE_URL . $this->resultPath()])[0];
        self::assertSame(303, $status);
        self::assertSame([[$this->ids['ben'], 1, 7]], $this->results());
    }

    public function testCrossOriginAndHeaderlessPostsAreForbiddenWithoutWrites(): void
    {
        $body = ['places' => [$this->ids['anna'] => '1'], 'action' => 'start', 'playerId' => $this->ids['carl']];
        $variants = [
            [],
            ['Origin: http://muckidirve.ddev.site'],
            ['Origin: https://evil.example'],
            ['Origin: https://muckidirve.ddev.site:8443'],
            ['Origin: null', 'Referer: ' . self::BASE_URL . '/familygames'],
            ['Referer: https://evil.example/familygames'],
        ];
        $paths = [$this->resultPath(), $this->resultPath() . '/running', $this->sessionPath() . '/participant'];
        foreach ($variants as $headers) {
            foreach ($paths as $path) {
                self::assertSame(403, $this->request('POST', $path, $body, $headers)[0], $path . ' ' . implode(',', $headers));
            }
        }
        self::assertSame([], $this->results());
        self::assertSame('planned', $this->gameStatus());
        self::assertSame(2, $this->participantCount());
    }

    public function testNotFoundAndMalformedInput(): void
    {
        $origin = ['Origin: ' . self::BASE_URL];
        $otherSession = '/familygames/session/' . Uuid::randomHex();
        self::assertSame(404, $this->request('GET', $otherSession)[0]);
        self::assertSame(404, $this->request('GET', '/familygames/session/not-a-uuid')[0]);
        self::assertSame(404, $this->request('GET', $otherSession . '/game/' . $this->ids['round'])[0]);
        self::assertSame(404, $this->request('POST', $otherSession . '/game/' . $this->ids['round'], ['places' => [$this->ids['anna'] => '1']], $origin)[0]);
        self::assertSame(404, $this->request('POST', $this->sessionPath() . '/game/zz', [], $origin)[0]);

        $malformed = [
            ['places' => 'x'],
            ['places' => [$this->ids['anna'] => ['1']]],
            ['places' => [$this->ids['anna'] => 'abc']],
            ['places' => [$this->ids['anna'] => '-1']],
            ['places' => [$this->ids['anna'] => '0']],
            ['places' => [$this->ids['anna'] => '99999999999999999999']],
            ['places' => [$this->ids['anna'] => '3']],
            ['places' => [$this->ids['carl'] => '1']],
            ['places' => ['nope' => '1']],
        ];
        foreach ($malformed as $body) {
            [$status, , $html] = $this->request('POST', $this->resultPath(), $body, $origin);
            self::assertSame(422, $status, (string) json_encode($body));
            self::assertStringContainsString('role="alert"', $html);
        }
        self::assertSame([], $this->results());
        self::assertSame('planned', $this->gameStatus());
    }

    public function testOutOfRangeChoiceHasExplicitDidNotPlaySelectionAfterError(): void
    {
        [$status, , $html] = $this->request('POST', $this->resultPath(), [
            'places' => [$this->ids['anna'] => '3', $this->ids['ben'] => '2'],
        ], ['Origin: ' . self::BASE_URL]);

        self::assertSame(422, $status);
        self::assertStringContainsString('name="places[' . $this->ids['anna'] . ']" value="" checked', $html);
        self::assertStringContainsString('name="places[' . $this->ids['ben'] . ']" value="2" checked', $html);
        self::assertSame([], $this->results());
    }

    public function testRunningTransitionsAndParticipantAddition(): void
    {
        $origin = ['Origin: ' . self::BASE_URL];
        $running = $this->resultPath() . '/running';
        self::assertSame(303, $this->request('POST', $running, ['action' => 'start'], $origin)[0]);
        self::assertSame('running', $this->gameStatus());
        self::assertStringContainsString('Läuft', $this->request('GET', '/familygames')[2]);
        [$status, , $html] = $this->request('POST', $running, ['action' => 'start'], $origin);
        self::assertSame(422, $status);
        self::assertStringContainsString('nicht möglich', $html);
        self::assertSame(422, $this->request('POST', $running, ['action' => 'delete'], $origin)[0]);
        self::assertSame(303, $this->request('POST', $running, ['action' => 'stop'], $origin)[0]);
        self::assertSame('planned', $this->gameStatus());

        $participant = $this->sessionPath() . '/participant';
        self::assertSame(303, $this->request('POST', $participant, ['playerId' => $this->ids['carl']], $origin)[0]);
        self::assertSame(3, $this->participantCount());
        self::assertSame(422, $this->request('POST', $participant, ['playerId' => $this->ids['carl']], $origin)[0]);
        self::assertSame(422, $this->request('POST', $participant, ['playerId' => ['x']], $origin)[0]);
        self::assertSame(3, $this->participantCount());
    }

    protected function sessionPath(): string
    {
        return '/familygames/session/' . $this->ids['session'];
    }

    protected function resultPath(): string
    {
        return $this->sessionPath() . '/game/' . $this->ids['round'];
    }

    /**
     * @param array<string, mixed> $form
     * @param list<string> $headers
     * @return array{int, array<string, string>, string}
     */
    protected function request(string $method, string $path, array $form = [], array $headers = []): array
    {
        $responseHeaders = [];
        $curl = curl_init(self::BASE_URL . $path);
        self::assertNotFalse($curl);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => false, // local DDEV test client only
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }

                return strlen($line);
            },
        ]);
        if ($method === 'POST') {
            curl_setopt($curl, CURLOPT_POST, true);
            curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($form));
        }
        $body = curl_exec($curl);
        self::assertIsString($body, curl_error($curl));

        return [(int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $responseHeaders, $body];
    }

    /** @return list<array{string, int, int}> */
    protected function results(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(player_id)) AS player_id, place, points FROM mucki_fg_result
             WHERE session_game_id = :r ORDER BY place, player_id',
            ['r' => Uuid::fromHexToBytes($this->ids['round'])],
        );

        return array_map(static fn (array $row): array => [(string) $row['player_id'], (int) $row['place'], (int) $row['points']], $rows);
    }

    protected function gameStatus(): string
    {
        return (string) $this->connection->fetchOne(
            'SELECT status FROM mucki_fg_session_game WHERE id = :r',
            ['r' => Uuid::fromHexToBytes($this->ids['round'])],
        );
    }

    protected function participantCount(): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM mucki_fg_session_player WHERE session_id = :s',
            ['s' => Uuid::fromHexToBytes($this->ids['session'])],
        );
    }

    protected function repository(string $entity): EntityRepository
    {
        return self::$kernel->getContainer()->get('mucki_fg_' . $entity . '.repository');
    }
}
