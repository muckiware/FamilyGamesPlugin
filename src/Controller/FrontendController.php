<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Controller;

use FamilyGamesPlugin\Framework\Routing\FamilyGamesRouteScope;
use FamilyGamesPlugin\Frontend\FrontendPageLoader;
use FamilyGamesPlugin\Frontend\FrontendRenderer;
use FamilyGamesPlugin\Frontend\SameOriginGuard;
use FamilyGamesPlugin\Session\FamilyGamesException;
use FamilyGamesPlugin\Session\IdNormalizer;
use FamilyGamesPlugin\Session\ParticipantService;
use FamilyGamesPlugin\Session\SessionGameService;
use Shopware\Core\Framework\Context;
use Shopware\Core\PlatformRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Login-free, server-rendered family games frontend. GET routes are read-only; every POST is checked by
 * SameOriginGuard before any read or write and answers 303 on success, 404 for unknown/foreign ids and
 * 422 (page re-rendered with the German message) for invalid input or domain errors.
 */
#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => [FamilyGamesRouteScope::ID], 'auth_required' => false])]
class FrontendController extends AbstractController
{
    protected const INVALID_INPUT = 'FAMILY_GAMES_INVALID_INPUT';
    protected const PLACE_PATTERN = '/^[1-9][0-9]{0,8}$/D';

    public function __construct(
        protected readonly SameOriginGuard $sameOriginGuard,
        protected readonly FrontendPageLoader $pageLoader,
        protected readonly FrontendRenderer $renderer,
        protected readonly SessionGameService $sessionGameService,
        protected readonly ParticipantService $participantService,
    ) {}

    #[Route(path: '/familygames', name: 'familygames.index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->renderer->render('index', ['sessions' => $this->pageLoader->indexPage($this->context())]);
    }

    #[Route(path: '/familygames/ranking', name: 'familygames.ranking', methods: ['GET'])]
    public function ranking(): Response
    {
        return $this->renderer->render('ranking', ['standings' => $this->pageLoader->rankingPage($this->context())]);
    }

    #[Route(path: '/familygames/session/{sessionId}', name: 'familygames.session', methods: ['GET'])]
    public function session(string $sessionId): Response
    {
        return $this->handle(fn (): Response => $this->sessionResponse($sessionId));
    }

    #[Route(path: '/familygames/session/{sessionId}/game/{sessionGameId}', name: 'familygames.result', methods: ['GET'])]
    public function result(string $sessionId, string $sessionGameId): Response
    {
        return $this->handle(fn (): Response => $this->renderer->render(
            'result',
            $this->pageLoader->resultPage($sessionId, $sessionGameId, $this->context()),
        ));
    }

    #[Route(path: '/familygames/session/{sessionId}/game/{sessionGameId}', name: 'familygames.result.save', methods: ['POST'])]
    public function saveResult(string $sessionId, string $sessionGameId, Request $request): Response
    {
        if (!$this->sameOriginGuard->isSameOrigin($request)) {
            return $this->forbidden();
        }

        return $this->handle(function () use ($sessionId, $sessionGameId, $request): Response {
            $page = $this->pageLoader->resultPage($sessionId, $sessionGameId, $this->context());
            $raw = $request->request->all()['places'] ?? [];
            $submitted = is_array($raw) ? $this->submittedChoices($raw) : [];
            try {
                $places = $this->parsePlaces($raw, count((array) ($page['participants'] ?? [])));
                $this->sessionGameService->saveResult($sessionId, $sessionGameId, $places, $this->context());
            } catch (FamilyGamesException $exception) {
                if ($exception->getErrorCode() === FamilyGamesException::NOT_FOUND) {
                    throw $exception;
                }

                return $this->renderer->render(
                    'result',
                    $page + ['error' => $exception->getMessage(), 'submitted' => $submitted],
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            }

            return $this->redirectToSession($sessionId);
        });
    }

    #[Route(path: '/familygames/session/{sessionId}/game/{sessionGameId}/running', name: 'familygames.running', methods: ['POST'])]
    public function running(string $sessionId, string $sessionGameId, Request $request): Response
    {
        if (!$this->sameOriginGuard->isSameOrigin($request)) {
            return $this->forbidden();
        }

        return $this->handleSessionAction($sessionId, function () use ($sessionId, $sessionGameId, $request): void {
            match ($request->request->all()['action'] ?? null) {
                'start' => $this->sessionGameService->markRunning($sessionId, $sessionGameId, $this->context()),
                'stop' => $this->sessionGameService->unmarkRunning($sessionId, $sessionGameId, $this->context()),
                default => throw new FamilyGamesException('Unbekannte Aktion.', self::INVALID_INPUT),
            };
        });
    }

    #[Route(path: '/familygames/session/{sessionId}/participant', name: 'familygames.participant', methods: ['POST'])]
    public function participant(string $sessionId, Request $request): Response
    {
        if (!$this->sameOriginGuard->isSameOrigin($request)) {
            return $this->forbidden();
        }

        return $this->handleSessionAction($sessionId, function () use ($sessionId, $request): void {
            $playerId = $request->request->all()['playerId'] ?? null;
            if (!is_string($playerId) || trim($playerId) === '') {
                throw new FamilyGamesException('Bitte einen Spieler auswählen.', self::INVALID_INPUT);
            }
            $this->participantService->addParticipant($sessionId, trim($playerId), $this->context());
        });
    }

    /** Runs a session-page write; domain errors re-render the session page with status 422. */
    protected function handleSessionAction(string $sessionId, \Closure $action): Response
    {
        return $this->handle(function () use ($sessionId, $action): Response {
            try {
                $action();
            } catch (FamilyGamesException $exception) {
                if ($exception->getErrorCode() === FamilyGamesException::NOT_FOUND) {
                    throw $exception;
                }

                return $this->sessionResponse($sessionId, $exception->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            return $this->redirectToSession($sessionId);
        });
    }

    /**
     * Blank values mean "did not play" and are skipped; everything else must be a positive integer place.
     *
     * @return array<string, int>
     */
    protected function parsePlaces(mixed $raw, int $participantCount): array
    {
        if (!is_array($raw)) {
            throw FamilyGamesException::invalidPlace(0, $participantCount);
        }
        $places = [];
        foreach ($raw as $playerId => $value) {
            if (!is_string($value)) {
                throw FamilyGamesException::invalidPlace(0, $participantCount);
            }
            if (trim($value) === '') {
                continue;
            }
            $normalizedId = IdNormalizer::normalize((string) $playerId)
                ?? throw FamilyGamesException::notParticipant((string) $playerId);
            if (preg_match(self::PLACE_PATTERN, $value) !== 1) {
                throw FamilyGamesException::invalidPlace(0, $participantCount);
            }
            $places[$normalizedId] = (int) $value;
        }

        return $places;
    }

    /**
     * Valid-looking choices to preselect again after a 422.
     *
     * @param array<mixed> $raw
     * @return array<string, string>
     */
    protected function submittedChoices(array $raw): array
    {
        $choices = [];
        foreach ($raw as $playerId => $value) {
            $normalizedId = IdNormalizer::normalize((string) $playerId);
            if ($normalizedId !== null && is_string($value) && preg_match(self::PLACE_PATTERN, $value) === 1) {
                $choices[$normalizedId] = $value;
            }
        }

        return $choices;
    }

    protected function sessionResponse(string $sessionId, ?string $error = null, int $status = Response::HTTP_OK): Response
    {
        $page = $this->pageLoader->sessionPage($sessionId, $this->context());

        return $this->renderer->render('session', $page + ['error' => $error], $status);
    }

    /** Maps FamilyGamesException::notFound() of page loading or services to a rendered 404 page. */
    protected function handle(\Closure $callback): Response
    {
        try {
            return $callback();
        } catch (FamilyGamesException $exception) {
            if ($exception->getErrorCode() !== FamilyGamesException::NOT_FOUND) {
                throw $exception;
            }

            return $this->renderer->render('base', ['error' => $exception->getMessage()], Response::HTTP_NOT_FOUND);
        }
    }

    protected function forbidden(): Response
    {
        return $this->renderer->render(
            'base',
            ['error' => 'Diese Aktion ist nur direkt von dieser Seite aus erlaubt.'],
            Response::HTTP_FORBIDDEN,
        );
    }

    protected function redirectToSession(string $sessionId): Response
    {
        return $this->redirectToRoute(
            'familygames.session',
            ['sessionId' => IdNormalizer::normalize($sessionId) ?? $sessionId],
            Response::HTTP_SEE_OTHER,
        );
    }

    protected function context(): Context
    {
        return Context::createCLIContext();
    }
}
