<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Session;

use Doctrine\DBAL\Connection;
use FamilyGamesPlugin\Core\Content\SessionGame\SessionGameEntity;
use FamilyGamesPlugin\Scoring\PlayerResult;
use FamilyGamesPlugin\Scoring\PointsScheme;
use FamilyGamesPlugin\Scoring\ResultCalculator;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Writes results and status changes of a session game. Every write locks the session game row
 * (SELECT ... FOR UPDATE) inside the transaction first, so concurrent saves are serialized.
 */
class SessionGameService
{
    public function __construct(
        protected readonly Connection $connection,
        protected readonly EntityRepository $sessionGameRepository,
        protected readonly EntityRepository $resultRepository,
        protected readonly ResultCalculator $resultCalculator,
    ) {}

    /** @param array<string, int> $placesByPlayerId only players who took part */
    public function saveResult(string $sessionId, string $sessionGameId, array $placesByPlayerId, Context $context): void
    {
        [$sessionId, $sessionGameId] = $this->normalizeIds($sessionId, $sessionGameId);

        $this->connection->transactional(function () use ($sessionId, $sessionGameId, $placesByPlayerId, $context): void {
            $status = $this->lockSessionGame($sessionId, $sessionGameId);
            $existingResultIds = $this->lockedResultIds($sessionGameId);
            $participantIds = $this->currentParticipantIds($sessionId);
            $sessionGame = $this->loadSessionGame($sessionGameId, $context);
            $this->validatePlaces($participantIds, $placesByPlayerId);

            $results = $this->resultCalculator->calculate(
                PointsScheme::fromArray($sessionGame->getGame()?->getPointsScheme() ?? []),
                $placesByPlayerId,
            );
            $this->replaceResults($sessionGameId, $existingResultIds, $results, $context);

            $newStatus = StatusRules::statusAfterSave($status, count($results));
            if ($newStatus !== $status) {
                $this->updateStatus($sessionGameId, $newStatus, $context);
            }
        });
    }

    public function markRunning(string $sessionId, string $sessionGameId, Context $context): void
    {
        $this->transition($sessionId, $sessionGameId, 'start', $context);
    }

    public function unmarkRunning(string $sessionId, string $sessionGameId, Context $context): void
    {
        $this->transition($sessionId, $sessionGameId, 'stop', $context);
    }

    /** @param 'start'|'stop' $action */
    protected function transition(string $sessionId, string $sessionGameId, string $action, Context $context): void
    {
        [$sessionId, $sessionGameId] = $this->normalizeIds($sessionId, $sessionGameId);

        $this->connection->transactional(function () use ($sessionId, $sessionGameId, $action, $context): void {
            $status = $this->lockSessionGame($sessionId, $sessionGameId);
            $allowed = $action === 'start'
                ? StatusRules::canMarkRunning($status)
                : StatusRules::canUnmarkRunning($status);
            if (!$allowed) {
                throw FamilyGamesException::transitionNotAllowed($status->value, $action);
            }
            $this->updateStatus($sessionGameId, $action === 'start' ? GameStatus::RUNNING : GameStatus::PLANNED, $context);
        });
    }

    /** @return array{string, string} normalized session id and session game id */
    protected function normalizeIds(string $sessionId, string $sessionGameId): array
    {
        $normalizedSessionId = IdNormalizer::normalize($sessionId);
        $normalizedSessionGameId = IdNormalizer::normalize($sessionGameId);
        if ($normalizedSessionId === null || $normalizedSessionGameId === null) {
            throw FamilyGamesException::notFound();
        }

        return [$normalizedSessionId, $normalizedSessionGameId];
    }

    /**
     * Locks the session game row and returns its current status; ownership is checked on the locked row.
     * Lock order shared with WriteGuardSubscriber/ResultLookup: session game row before result rows.
     */
    protected function lockSessionGame(string $sessionId, string $sessionGameId): GameStatus
    {
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(`session_id`)) AS `session_id`, `status`
             FROM `mucki_fg_session_game` WHERE `id` = :id FOR UPDATE',
            ['id' => IdNormalizer::toBytes($sessionGameId)],
        );
        if ($row === false || $row['session_id'] !== $sessionId) {
            throw FamilyGamesException::notFound();
        }

        return GameStatus::from((string) $row['status']);
    }

    /** @return list<string> ids of the current result rows, read with a locking (non-snapshot) read */
    protected function lockedResultIds(string $sessionGameId): array
    {
        return array_map('strval', $this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(`id`)) FROM `mucki_fg_result` WHERE `session_game_id` = :id FOR UPDATE',
            ['id' => IdNormalizer::toBytes($sessionGameId)],
        ));
    }

    /**
     * Current participant ids via a locking read (FOR SHARE), not the transaction's REPEATABLE READ snapshot,
     * so a participant removal committed after the snapshot was taken is honoured. Lock order: session game
     * row, result rows, then participant mappings. The active flag is deliberately not checked.
     *
     * @return array<string, true>
     */
    protected function currentParticipantIds(string $sessionId): array
    {
        $ids = $this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(`player_id`)) FROM `mucki_fg_session_player` WHERE `session_id` = :id FOR SHARE',
            ['id' => IdNormalizer::toBytes($sessionId)],
        );

        return array_fill_keys(array_map('strval', $ids), true);
    }

    /**
     * @param array<string, true> $participantIds
     * @param array<string, int> $placesByPlayerId
     */
    protected function validatePlaces(array $participantIds, array $placesByPlayerId): void
    {
        $participantCount = count($participantIds);
        foreach ($placesByPlayerId as $playerId => $place) {
            if (!isset($participantIds[(string) $playerId])) {
                throw FamilyGamesException::notParticipant((string) $playerId);
            }
            if (!is_int($place)) {
                throw FamilyGamesException::invalidPlace(0, $participantCount);
            }
            if ($place < 1 || $place > $participantCount) {
                throw FamilyGamesException::invalidPlace($place, $participantCount);
            }
        }
    }

    protected function loadSessionGame(string $sessionGameId, Context $context): SessionGameEntity
    {
        $criteria = new Criteria([$sessionGameId]);
        $criteria->addAssociation('session.players');
        $criteria->addAssociation('game');
        $sessionGame = $this->sessionGameRepository->search($criteria, $context)->first();
        if (!$sessionGame instanceof SessionGameEntity) {
            throw FamilyGamesException::notFound();
        }

        return $sessionGame;
    }

    /**
     * @param list<string> $existingResultIds
     * @param list<PlayerResult> $results
     */
    protected function replaceResults(string $sessionGameId, array $existingResultIds, array $results, Context $context): void
    {
        if ($existingResultIds !== []) {
            $this->resultRepository->delete(
                array_map(static fn (string $id): array => ['id' => $id], $existingResultIds),
                $context,
            );
        }
        if ($results === []) {
            return;
        }
        $this->resultRepository->create(array_map(static fn (PlayerResult $result): array => [
            'id' => Uuid::randomHex(),
            'sessionGameId' => $sessionGameId,
            'playerId' => $result->playerId,
            'place' => $result->place,
            'points' => $result->points,
        ], $results), $context);
    }

    protected function updateStatus(string $sessionGameId, GameStatus $status, Context $context): void
    {
        $this->sessionGameRepository->update([['id' => $sessionGameId, 'status' => $status->value]], $context);
    }
}
