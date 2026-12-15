<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Frontend;

use FamilyGamesPlugin\Core\Content\Session\SessionEntity;
use FamilyGamesPlugin\Core\Content\SessionGame\SessionGameEntity;
use FamilyGamesPlugin\Session\FamilyGamesException;
use FamilyGamesPlugin\Session\GameStatus;
use FamilyGamesPlugin\Session\IdNormalizer;
use FamilyGamesPlugin\Session\ParticipantService;
use FamilyGamesPlugin\Session\PlayerDisplayName;
use FamilyGamesPlugin\Standings\StandingRow;
use FamilyGamesPlugin\Standings\StandingsReader;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;

/**
 * Read-only view data for the frontend pages. Unknown/malformed ids and session games of another session
 * raise FamilyGamesException::notFound().
 */
class FrontendPageLoader
{
    public function __construct(
        protected readonly EntityRepository $sessionRepository,
        protected readonly EntityRepository $sessionGameRepository,
        protected readonly StandingsReader $standingsReader,
        protected readonly ParticipantService $participantService,
    ) {}

    /** @return list<array<string, mixed>> sessions with a running game first, then start date descending */
    public function indexPage(Context $context): array
    {
        $criteria = new Criteria();
        $criteria->addAssociation('sessionGames');
        $criteria->addAssociation('players');
        $criteria->addSorting(new FieldSorting('startDate', FieldSorting::DESCENDING), new FieldSorting('createdAt', FieldSorting::DESCENDING));

        $running = [];
        $others = [];
        foreach ($this->sessionRepository->search($criteria, $context)->getEntities() as $session) {
            if (!$session instanceof SessionEntity) {
                continue;
            }
            $statuses = array_map(
                static fn (SessionGameEntity $game): string => $game->getStatus(),
                array_values($session->getSessionGames()?->getElements() ?? []),
            );
            $row = $this->sessionSummary($session) + [
                'running' => in_array(GameStatus::RUNNING->value, $statuses, true),
                'gameCount' => count($statuses),
                'playedCount' => count(array_keys($statuses, GameStatus::PLAYED->value, true)),
                'playerCount' => $session->getPlayers()?->count() ?? 0,
            ];
            $row['running'] ? $running[] = $row : $others[] = $row;
        }

        return [...$running, ...$others];
    }

    /** @return list<StandingRow> */
    public function rankingPage(Context $context): array
    {
        return $this->standingsReader->allTime($context);
    }

    /** @return array<string, mixed> */
    public function sessionPage(string $sessionId, Context $context): array
    {
        $session = $this->loadSession($sessionId, $context);
        $games = [];
        foreach ($this->sortedGames($session) as $sessionGame) {
            $games[] = [
                'id' => $sessionGame->getId(),
                'name' => $sessionGame->getGame()?->getName() ?? '',
                'description' => $sessionGame->getGame()?->getDescription(),
                'pointsScheme' => $sessionGame->getGame()?->getPointsScheme() ?? [],
                'status' => $sessionGame->getStatus(),
                'position' => $sessionGame->getPosition(),
                'results' => $this->gamePlacements($sessionGame),
            ];
        }
        $selectable = [];
        foreach ($this->participantService->selectablePlayers($session->getId(), $context) as $player) {
            $selectable[] = ['id' => $player->getId(), 'displayName' => PlayerDisplayName::of($player)];
        }

        return [
            'session' => $this->sessionSummary($session),
            'standings' => $this->standingsReader->forSession($session->getId(), $context),
            'games' => $games,
            'selectablePlayers' => $selectable,
        ];
    }

    /** @return array<string, mixed> */
    public function resultPage(string $sessionId, string $sessionGameId, Context $context): array
    {
        $session = $this->loadSession($sessionId, $context);
        $normalizedGameId = IdNormalizer::normalize($sessionGameId) ?? throw FamilyGamesException::notFound();
        $criteria = new Criteria([$normalizedGameId]);
        $criteria->addAssociation('game');
        $criteria->addAssociation('results');
        $sessionGame = $this->sessionGameRepository->search($criteria, $context)->first();
        if (!$sessionGame instanceof SessionGameEntity || $sessionGame->getSessionId() !== $session->getId()) {
            throw FamilyGamesException::notFound();
        }

        $places = [];
        foreach ($sessionGame->getResults() ?? [] as $result) {
            $places[$result->getPlayerId()] = $result->getPlace();
        }

        return [
            'session' => $this->sessionSummary($session),
            'game' => [
                'id' => $sessionGame->getId(),
                'name' => $sessionGame->getGame()?->getName() ?? '',
                'description' => $sessionGame->getGame()?->getDescription(),
                'pointsScheme' => $sessionGame->getGame()?->getPointsScheme() ?? [],
                'status' => $sessionGame->getStatus(),
            ],
            'participants' => $this->participants($session),
            'places' => $places,
        ];
    }

    protected function loadSession(string $sessionId, Context $context): SessionEntity
    {
        $normalized = IdNormalizer::normalize($sessionId) ?? throw FamilyGamesException::notFound();
        $criteria = new Criteria([$normalized]);
        $criteria->addAssociation('players.media');
        $criteria->addAssociation('sessionGames.game');
        $criteria->addAssociation('sessionGames.results.player.media');
        $session = $this->sessionRepository->search($criteria, $context)->first();
        if (!$session instanceof SessionEntity) {
            throw FamilyGamesException::notFound();
        }

        return $session;
    }

    /** @return array{id: string, title: ?string, startDate: \DateTimeInterface} */
    protected function sessionSummary(SessionEntity $session): array
    {
        return ['id' => $session->getId(), 'title' => $session->getTitle(), 'startDate' => $session->getStartDate()];
    }

    /** @return list<SessionGameEntity> */
    protected function sortedGames(SessionEntity $session): array
    {
        $games = array_values(array_filter(
            $session->getSessionGames()?->getElements() ?? [],
            static fn (mixed $game): bool => $game instanceof SessionGameEntity,
        ));
        usort($games, static fn (SessionGameEntity $a, SessionGameEntity $b): int =>
            $a->getPosition() <=> $b->getPosition() ?: strcmp($a->getId(), $b->getId()));

        return $games;
    }

    /** @return list<array{place: int, points: int, playerId: string, displayName: string, gender: ?string, mediaUrl: ?string}> */
    protected function gamePlacements(SessionGameEntity $sessionGame): array
    {
        if ($sessionGame->getStatus() !== GameStatus::PLAYED->value) {
            return [];
        }
        $rows = [];
        foreach ($sessionGame->getResults() ?? [] as $result) {
            $player = $result->getPlayer();
            $rows[] = [
                'place' => $result->getPlace(),
                'points' => $result->getPoints(),
                'playerId' => $result->getPlayerId(),
                'displayName' => $player === null ? 'Unbekannter Spieler' : PlayerDisplayName::of($player),
                'gender' => $player?->getGender(),
                'mediaUrl' => $player?->getMedia()?->getUrl() ?: null,
            ];
        }
        usort($rows, static fn (array $a, array $b): int =>
            $a['place'] <=> $b['place']
            ?: PlayerDisplayName::compare($a['displayName'], $b['displayName'])
            ?: strcmp($a['playerId'], $b['playerId']));

        return $rows;
    }

    /** @return list<array{id: string, displayName: string, gender: ?string, mediaUrl: ?string}> participants sorted by display name */
    protected function participants(SessionEntity $session): array
    {
        $rows = [];
        foreach ($session->getPlayers() ?? [] as $player) {
            $rows[] = [
                'id' => $player->getId(), 'displayName' => PlayerDisplayName::of($player),
                'gender' => $player->getGender(), 'mediaUrl' => $player->getMedia()?->getUrl() ?: null,
            ];
        }
        usort($rows, static fn (array $a, array $b): int =>
            PlayerDisplayName::compare($a['displayName'], $b['displayName']) ?: strcmp($a['id'], $b['id']));

        return $rows;
    }
}
