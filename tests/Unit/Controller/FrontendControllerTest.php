<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Tests\Unit\Controller;

use FamilyGamesPlugin\Controller\FrontendController;
use FamilyGamesPlugin\Framework\Routing\FamilyGamesRouteScope;
use FamilyGamesPlugin\Frontend\FrontendPageLoader;
use FamilyGamesPlugin\Frontend\FrontendRenderer;
use FamilyGamesPlugin\Frontend\SameOriginGuard;
use FamilyGamesPlugin\Session\FamilyGamesException;
use FamilyGamesPlugin\Session\ParticipantService;
use FamilyGamesPlugin\Session\SessionGameService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Adapter\Twig\TemplateFinderInterface;
use Shopware\Core\Framework\Routing\ApiContextRouteScopeDependant;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\RouterInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

class FrontendControllerTest extends TestCase
{
    protected const SESSION = '0123456789abcdef0123456789abcdef';
    protected const GAME = 'fedcba9876543210fedcba9876543210';
    protected const P1 = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    protected const P2 = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
    protected const ORIGIN = 'https://games.example';

    protected FrontendPageLoader&MockObject $loader;
    protected SessionGameService&MockObject $sessionGames;
    protected ParticipantService&MockObject $participants;

    protected function setUp(): void
    {
        $this->loader = $this->createMock(FrontendPageLoader::class);
        $this->sessionGames = $this->createMock(SessionGameService::class);
        $this->participants = $this->createMock(ParticipantService::class);
        $this->loader->method('resultPage')->willReturn([
            'session' => ['id' => self::SESSION, 'title' => 'Abend', 'startDate' => null],
            'game' => ['id' => self::GAME, 'name' => 'Uno', 'status' => 'planned'],
            'participants' => [['id' => self::P1, 'displayName' => 'Anna'], ['id' => self::P2, 'displayName' => 'Ben']],
            'places' => [],
        ]);
    }

    protected function controller(): FrontendController
    {
        $p = '@FamilyGamesPlugin/familygames/';
        $twig = new Environment(new ArrayLoader([
            $p . 'base.html.twig' => 'base|{{ error|default("") }}',
            $p . 'index.html.twig' => 'index|{{ sessions|length }}',
            $p . 'ranking.html.twig' => 'ranking|{{ standings|length }}',
            $p . 'session.html.twig' => 'session|{{ error|default("") }}',
            $p . 'result.html.twig' => 'result|{{ error|default("") }}|{% for id, v in submitted|default({}) %}{{ id }}={{ v }};{% endfor %}',
        ]));
        $finder = $this->createMock(TemplateFinderInterface::class);
        $finder->method('find')->willReturnArgument(0);

        $controller = new FrontendController(
            new SameOriginGuard(),
            $this->loader,
            new FrontendRenderer($finder, $twig),
            $this->sessionGames,
            $this->participants,
        );
        $router = $this->createMock(RouterInterface::class);
        $router->method('generate')->willReturnCallback(
            static fn (string $name, array $params = []): string => '/' . $name . '/' . implode('/', $params),
        );
        $container = new Container();
        $container->set('router', $router);
        $controller->setContainer($container);

        return $controller;
    }

    /** @param array<string, mixed> $body */
    protected function post(array $body, ?string $origin = self::ORIGIN): Request
    {
        $request = Request::create(self::ORIGIN . '/familygames/x', 'POST', $body);
        if ($origin !== null) {
            $request->headers->set('Origin', $origin);
        }

        return $request;
    }

    public function testRouteScopeIsOwnAndNotApiDependant(): void
    {
        $scope = new FamilyGamesRouteScope();
        self::assertSame('familygames', $scope->getId());
        self::assertSame('familygames', FamilyGamesRouteScope::ID);
        self::assertTrue($scope->isAllowedPath('/familygames/ranking'));
        self::assertFalse($scope->isAllowedPath('/api/_info/version'));
        self::assertTrue($scope->isAllowed(new Request()));
        self::assertNotContains(ApiContextRouteScopeDependant::class, class_implements(FamilyGamesRouteScope::class));
    }

    public function testRoutesArePublicOwnScopeWithExactPaths(): void
    {
        $expected = [
            'familygames.index' => ['/familygames', ['GET']],
            'familygames.ranking' => ['/familygames/ranking', ['GET']],
            'familygames.session' => ['/familygames/session/{sessionId}', ['GET']],
            'familygames.result' => ['/familygames/session/{sessionId}/game/{sessionGameId}', ['GET']],
            'familygames.result.save' => ['/familygames/session/{sessionId}/game/{sessionGameId}', ['POST']],
            'familygames.running' => ['/familygames/session/{sessionId}/game/{sessionGameId}/running', ['POST']],
            'familygames.participant' => ['/familygames/session/{sessionId}/participant', ['POST']],
        ];
        $class = new \ReflectionClass(FrontendController::class);
        $classRoute = $class->getAttributes(Route::class)[0]->newInstance();
        self::assertSame(['_routeScope' => ['familygames'], 'auth_required' => false], $classRoute->defaults);

        $actual = [];
        foreach ($class->getMethods() as $method) {
            foreach ($method->getAttributes(Route::class) as $attribute) {
                $route = $attribute->newInstance();
                $actual[(string) $route->name] = [$route->path, $route->methods];
                $defaults = array_merge($classRoute->defaults, $route->defaults);
                self::assertSame(['familygames'], $defaults['_routeScope']);
                self::assertFalse($defaults['auth_required']);
            }
        }
        ksort($actual);
        ksort($expected);
        self::assertSame($expected, $actual);
    }

    public function testGetPagesRender200(): void
    {
        $this->loader->method('indexPage')->willReturn([['id' => self::SESSION]]);
        $this->loader->method('rankingPage')->willReturn([]);
        $this->loader->method('sessionPage')->willReturn(['session' => ['id' => self::SESSION]]);
        $c = $this->controller();

        self::assertSame([200, 'index|1'], $this->summary($c->index()));
        self::assertSame([200, 'ranking|0'], $this->summary($c->ranking()));
        self::assertSame([200, 'session|'], $this->summary($c->session(self::SESSION)));
        self::assertSame([200, 'result||'], $this->summary($c->result(self::SESSION, self::GAME)));
    }

    public function testNotFoundOnGetRenders404(): void
    {
        $this->loader->method('sessionPage')->willThrowException(FamilyGamesException::notFound());
        $response = $this->controller()->session('not-a-uuid');
        self::assertSame(404, $response->getStatusCode());
        self::assertStringContainsString('nicht gefunden', (string) $response->getContent());
    }

    /** @return iterable<string, array{string}> */
    public static function postActions(): iterable
    {
        yield 'save' => ['save'];
        yield 'running' => ['running'];
        yield 'participant' => ['participant'];
    }

    #[DataProvider('postActions')]
    public function testPostWithoutSameOriginIsForbiddenBeforeAnyWork(string $action): void
    {
        $this->loader->expects(self::never())->method(self::anything());
        $this->sessionGames->expects(self::never())->method(self::anything());
        $this->participants->expects(self::never())->method(self::anything());
        $c = $this->controller();
        foreach ([null, 'https://evil.example', 'http://games.example', 'https://games.example:8443'] as $origin) {
            $request = $this->post(['places' => [self::P1 => '1'], 'action' => 'start', 'playerId' => self::P1], $origin);
            $response = match ($action) {
                'save' => $c->saveResult(self::SESSION, self::GAME, $request),
                'running' => $c->running(self::SESSION, self::GAME, $request),
                default => $c->participant(self::SESSION, $request),
            };
            self::assertSame(403, $response->getStatusCode());
        }
    }

    public function testSaveConvertsPlacesIgnoresBlanksAndRedirects(): void
    {
        $this->sessionGames->expects(self::once())->method('saveResult')
            ->with(self::SESSION, self::GAME, [self::P1 => 1, self::P2 => 2]);
        $response = $this->controller()->saveResult(self::SESSION, self::GAME, $this->post([
            'places' => [self::P1 => '1', strtoupper(self::P2) => '2', 'cccccccccccccccccccccccccccccccc' => ''],
        ]));
        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/familygames.session/' . self::SESSION, $response->headers->get('Location'));
    }

    public function testSaveWithoutPlacesClearsResults(): void
    {
        $this->sessionGames->expects(self::once())->method('saveResult')->with(self::SESSION, self::GAME, []);
        self::assertSame(303, $this->controller()->saveResult(self::SESSION, self::GAME, $this->post([]))->getStatusCode());
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function malformedPlaces(): iterable
    {
        yield 'places scalar' => [['places' => '1']];
        yield 'nested array' => [['places' => [self::P1 => ['1']]]];
        yield 'non-integer' => [['places' => [self::P1 => 'x']]];
        yield 'decimal' => [['places' => [self::P1 => '1.5']]];
        yield 'negative' => [['places' => [self::P1 => '-1']]];
        yield 'zero' => [['places' => [self::P1 => '0']]];
        yield 'overflow' => [['places' => [self::P1 => '99999999999999999999999']]];
        yield 'invalid player key' => [['places' => ['nope' => '1']]];
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('malformedPlaces')]
    public function testMalformedPlacesRerender422WithoutWrite(array $body): void
    {
        $this->sessionGames->expects(self::never())->method('saveResult');
        $response = $this->controller()->saveResult(self::SESSION, self::GAME, $this->post($body));
        self::assertSame(422, $response->getStatusCode());
        self::assertStringStartsWith('result|', (string) $response->getContent());
        self::assertStringNotContainsString('result||', (string) $response->getContent());
    }

    public function testDomainErrorRerendersWithMessageAndSubmittedChoices(): void
    {
        $this->sessionGames->method('saveResult')->willThrowException(FamilyGamesException::invalidPlace(3, 2));
        $response = $this->controller()->saveResult(self::SESSION, self::GAME, $this->post(['places' => [self::P1 => '1', self::P2 => '3']]));
        self::assertSame(422, $response->getStatusCode());
        self::assertSame(
            'result|Ungültige Platzierung 3. Erlaubt sind die Plätze 1 bis 2.|' . self::P1 . '=1;' . self::P2 . '=3;',
            $response->getContent(),
        );
    }

    public function testSaveNotFoundGives404(): void
    {
        $this->sessionGames->method('saveResult')->willThrowException(FamilyGamesException::notFound());
        self::assertSame(404, $this->controller()->saveResult(self::SESSION, self::GAME, $this->post([]))->getStatusCode());
    }

    public function testSaveOnForeignOrMalformedSessionGame404BeforeWrite(): void
    {
        $loader = $this->createMock(FrontendPageLoader::class);
        $loader->method('resultPage')->willThrowException(FamilyGamesException::notFound());
        $this->loader = $loader;
        $this->sessionGames->expects(self::never())->method('saveResult');
        self::assertSame(404, $this->controller()->saveResult(self::SESSION, 'zz', $this->post(['places' => ['x' => 'y']]))->getStatusCode());
    }

    public function testRunningStartStopAndUnknownAction(): void
    {
        $this->sessionGames->expects(self::once())->method('markRunning')->with(self::SESSION, self::GAME);
        $this->sessionGames->expects(self::once())->method('unmarkRunning')->with(self::SESSION, self::GAME);
        $this->loader->method('sessionPage')->willReturn(['session' => ['id' => self::SESSION]]);
        $c = $this->controller();
        self::assertSame(303, $c->running(self::SESSION, self::GAME, $this->post(['action' => 'start']))->getStatusCode());
        self::assertSame(303, $c->running(self::SESSION, self::GAME, $this->post(['action' => 'stop']))->getStatusCode());
        foreach ([['action' => 'delete'], [], ['action' => ['start']]] as $body) {
            $response = $c->running(self::SESSION, self::GAME, $this->post($body));
            self::assertSame(422, $response->getStatusCode());
            self::assertSame('session|Unbekannte Aktion.', $response->getContent());
        }
    }

    public function testRunningTransitionErrorIs422AndNotFoundIs404(): void
    {
        $this->sessionGames->method('markRunning')->willThrowException(FamilyGamesException::transitionNotAllowed('played', 'start'));
        $this->sessionGames->method('unmarkRunning')->willThrowException(FamilyGamesException::notFound());
        $this->loader->method('sessionPage')->willReturn(['session' => ['id' => self::SESSION]]);
        $c = $this->controller();
        $response = $c->running(self::SESSION, self::GAME, $this->post(['action' => 'start']));
        self::assertSame(422, $response->getStatusCode());
        self::assertStringContainsString('Gespielt', (string) $response->getContent());
        self::assertSame(404, $c->running(self::SESSION, self::GAME, $this->post(['action' => 'stop']))->getStatusCode());
    }

    public function testParticipantAddRedirectsAndRejectsMalformedInput(): void
    {
        $this->participants->expects(self::once())->method('addParticipant')->with(self::SESSION, self::P1);
        $this->loader->method('sessionPage')->willReturn(['session' => ['id' => self::SESSION]]);
        $c = $this->controller();
        self::assertSame(303, $c->participant(self::SESSION, $this->post(['playerId' => self::P1]))->getStatusCode());
        foreach ([['playerId' => [self::P1]], [], ['playerId' => '']] as $body) {
            self::assertSame(422, $c->participant(self::SESSION, $this->post($body))->getStatusCode());
        }
    }

    public function testParticipantDomainErrors(): void
    {
        $this->participants->method('addParticipant')->willThrowException(FamilyGamesException::playerNotSelectable(self::P1));
        $this->loader->method('sessionPage')->willReturn(['session' => ['id' => self::SESSION]]);
        $response = $this->controller()->participant(self::SESSION, $this->post(['playerId' => self::P1]));
        self::assertSame(422, $response->getStatusCode());
        self::assertStringContainsString('kann dieser Session nicht hinzugefügt werden', (string) $response->getContent());
    }

    /** @return array{int, string} */
    protected function summary(Response $response): array
    {
        return [$response->getStatusCode(), (string) $response->getContent()];
    }
}
