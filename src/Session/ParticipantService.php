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
use FamilyGamesPlugin\Core\Content\Player\PlayerCollection;
use FamilyGamesPlugin\Core\Content\Player\PlayerEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\NotFilter;

/**
 * Adds participants to a session. Additions lock the session row (SELECT ... FOR UPDATE) and re-check
 * the mapping with a locking read, so two concurrent additions of the same player cannot both insert.
 */
class ParticipantService
{
    public function __construct(
        protected readonly Connection $connection,
        protected readonly EntityRepository $playerRepository,
        protected readonly EntityRepository $sessionPlayerRepository,
    ) {}

    public function addParticipant(string $sessionId, string $playerId, Context $context): void
    {
        $normalizedSessionId = IdNormalizer::normalize($sessionId) ?? throw FamilyGamesException::notFound();
        $normalizedPlayerId = IdNormalizer::normalize($playerId) ?? throw FamilyGamesException::playerNotSelectable($playerId);

        $this->connection->transactional(function () use ($normalizedSessionId, $normalizedPlayerId, $context): void {
            $this->lockSession($normalizedSessionId);
            $player = $this->playerRepository->search(new Criteria([$normalizedPlayerId]), $context)->first();
            if (!$player instanceof PlayerEntity || !$player->isActive()
                || $this->isParticipant($normalizedSessionId, $normalizedPlayerId)
            ) {
                throw FamilyGamesException::playerNotSelectable($normalizedPlayerId);
            }
            $this->sessionPlayerRepository->create(
                [['sessionId' => $normalizedSessionId, 'playerId' => $normalizedPlayerId]],
                $context,
            );
        });
    }

    /** Active players that are not yet participants, sorted by display name (case-insensitive). */
    public function selectablePlayers(string $sessionId, Context $context): PlayerCollection
    {
        $normalizedSessionId = IdNormalizer::normalize($sessionId) ?? throw FamilyGamesException::notFound();
        $sessionBytes = IdNormalizer::toBytes($normalizedSessionId);
        if ($this->connection->fetchOne('SELECT 1 FROM `mucki_fg_session` WHERE `id` = :id', ['id' => $sessionBytes]) === false) {
            throw FamilyGamesException::notFound();
        }
        $participantIds = array_map('strval', $this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(`player_id`)) FROM `mucki_fg_session_player` WHERE `session_id` = :id',
            ['id' => $sessionBytes],
        ));

        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('active', true));
        if ($participantIds !== []) {
            $criteria->addFilter(new NotFilter(NotFilter::CONNECTION_AND, [new EqualsAnyFilter('id', $participantIds)]));
        }
        $players = array_values(array_filter(
            $this->playerRepository->search($criteria, $context)->getEntities()->getElements(),
            static fn (mixed $player): bool => $player instanceof PlayerEntity,
        ));
        usort($players, static fn (PlayerEntity $left, PlayerEntity $right): int =>
            PlayerDisplayName::compare(PlayerDisplayName::of($left), PlayerDisplayName::of($right))
            ?: strcmp($left->getId(), $right->getId()),
        );

        return new PlayerCollection($players);
    }

    protected function lockSession(string $sessionId): void
    {
        $exists = $this->connection->fetchOne(
            'SELECT 1 FROM `mucki_fg_session` WHERE `id` = :id FOR UPDATE',
            ['id' => IdNormalizer::toBytes($sessionId)],
        );
        if ($exists === false) {
            throw FamilyGamesException::notFound();
        }
    }

    protected function isParticipant(string $sessionId, string $playerId): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM `mucki_fg_session_player`
             WHERE `session_id` = :sessionId AND `player_id` = :playerId FOR UPDATE',
            ['sessionId' => IdNormalizer::toBytes($sessionId), 'playerId' => IdNormalizer::toBytes($playerId)],
        ) !== false;
    }
}
