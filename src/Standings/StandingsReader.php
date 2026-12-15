<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Standings;

use Doctrine\DBAL\Connection;
use FamilyGamesPlugin\Core\Content\Player\PlayerEntity;
use FamilyGamesPlugin\Session\FamilyGamesException;
use FamilyGamesPlugin\Session\GameStatus;
use FamilyGamesPlugin\Session\IdNormalizer;
use FamilyGamesPlugin\Session\PlayerDisplayName;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;

/**
 * Standings: points and gamesPlayed only count results of `played` session games (sums via DBAL),
 * names and media come from the player repository, ranking from StandingsRanker.
 */
class StandingsReader
{
    public function __construct(
        protected readonly Connection $connection,
        protected readonly EntityRepository $playerRepository,
        protected readonly StandingsRanker $standingsRanker,
    ) {}

    /** @return list<StandingRow> all participants of the session, 0 points if they have none */
    public function forSession(string $sessionId, Context $context): array
    {
        $sessionId = IdNormalizer::normalize($sessionId) ?? throw FamilyGamesException::notFound();
        $sums = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`participant`.`player_id`)) AS `player_id`,
                    COALESCE(SUM(CASE WHEN `session_game`.`id` IS NOT NULL THEN `result`.`points` ELSE 0 END), 0) AS `points`,
                    COUNT(`session_game`.`id`) AS `games_played`
             FROM `mucki_fg_session_player` `participant`
             LEFT JOIN `mucki_fg_result` `result` ON `result`.`player_id` = `participant`.`player_id`
             LEFT JOIN `mucki_fg_session_game` `session_game` ON `session_game`.`id` = `result`.`session_game_id`
                 AND `session_game`.`session_id` = `participant`.`session_id`
                 AND `session_game`.`status` = :played
             WHERE `participant`.`session_id` = :sessionId
             GROUP BY `participant`.`player_id`',
            ['sessionId' => IdNormalizer::toBytes($sessionId), 'played' => GameStatus::PLAYED->value],
        );

        return $this->build($sums, $context);
    }

    /** @return list<StandingRow> active players plus inactive players that have at least one result */
    public function allTime(Context $context): array
    {
        $sums = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`player`.`id`)) AS `player_id`,
                    COALESCE(SUM(CASE WHEN `session_game`.`status` = :played THEN `result`.`points` ELSE 0 END), 0) AS `points`,
                    COUNT(CASE WHEN `session_game`.`status` = :played THEN `result`.`id` END) AS `games_played`
             FROM `mucki_fg_player` `player`
             LEFT JOIN `mucki_fg_result` `result` ON `result`.`player_id` = `player`.`id`
             LEFT JOIN `mucki_fg_session_game` `session_game` ON `session_game`.`id` = `result`.`session_game_id`
             GROUP BY `player`.`id`, `player`.`active`
             HAVING `player`.`active` = 1 OR COUNT(`result`.`id`) > 0',
            ['played' => GameStatus::PLAYED->value],
        );

        return $this->build($sums, $context);
    }

    /**
     * @param list<array<string, mixed>> $sums
     * @return list<StandingRow>
     */
    protected function build(array $sums, Context $context): array
    {
        if ($sums === []) {
            return [];
        }
        $criteria = new Criteria(array_map(static fn (array $row): string => (string) $row['player_id'], $sums));
        $criteria->addAssociation('media');
        $players = $this->playerRepository->search($criteria, $context)->getEntities();

        $rows = [];
        foreach ($sums as $sum) {
            $player = $players->get((string) $sum['player_id']);
            if (!$player instanceof PlayerEntity) {
                continue;
            }
            $url = $player->getMedia()?->getUrl();
            $rows[] = [
                'playerId' => $player->getId(),
                'displayName' => PlayerDisplayName::of($player),
                'mediaUrl' => $url !== null && $url !== '' ? $url : null,
                'gender' => $player->getGender(),
                'points' => (int) $sum['points'],
                'gamesPlayed' => (int) $sum['games_played'],
            ];
        }

        return $this->standingsRanker->rank($rows);
    }
}
