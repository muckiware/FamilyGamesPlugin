<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Tests\Unit\Standings;

use Doctrine\DBAL\Connection;
use FamilyGamesPlugin\Core\Content\Player\PlayerCollection;
use FamilyGamesPlugin\Core\Content\Player\PlayerEntity;
use FamilyGamesPlugin\Session\FamilyGamesException;
use FamilyGamesPlugin\Standings\StandingRow;
use FamilyGamesPlugin\Standings\StandingsRanker;
use FamilyGamesPlugin\Standings\StandingsReader;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Content\Media\MediaEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\Uuid\Uuid;

class StandingsReaderTest extends TestCase
{
    protected const SESSION = '0190a0b0c0d0e0f00000000000000001';
    protected const ANNA = '0190a0b0c0d0e0f000000000000000a1';
    protected const BEN = '0190a0b0c0d0e0f000000000000000b2';
    protected const OPA = '0190a0b0c0d0e0f000000000000000c3';

    /** @var list<array{string, array<string, mixed>}> */
    protected array $queries = [];
    /** @var list<array<string, mixed>> */
    protected array $sums = [];
    protected ?Criteria $playerCriteria = null;
    protected int $playerSearches = 0;

    public function testForSessionRanksParticipantsWithDisplayNameMediaAndZeroPoints(): void
    {
        $this->sums = [
            ['player_id' => self::ANNA, 'points' => '13', 'games_played' => '2'],
            ['player_id' => self::BEN, 'points' => '0', 'games_played' => '0'],
            ['player_id' => self::OPA, 'points' => '13', 'games_played' => '2'],
        ];

        $rows = $this->reader()->forSession(strtoupper(self::SESSION), Context::createDefaultContext());

        self::assertSame(
            [['Anni', 13, 2, 1, 'https://img/anna.png'], ['Opa', 13, 2, 1, null], ['Ben', 0, 0, 3, null]],
            array_map(static fn (StandingRow $row): array => [$row->displayName, $row->points, $row->gamesPlayed, $row->rank, $row->mediaUrl], $rows),
        );
        [$sql, $params] = $this->queries[0];
        self::assertStringContainsString('mucki_fg_session_player', $sql);
        self::assertSame(['sessionId' => Uuid::fromHexToBytes(self::SESSION), 'played' => 'played'], $params);
        self::assertSame([self::ANNA, self::BEN, self::OPA], $this->playerCriteria?->getIds());
        self::assertTrue($this->playerCriteria->hasAssociation('media'));
    }

    public function testAllTimeUsesPlayedFilterAndHistorySemanticsInSql(): void
    {
        $this->sums = [['player_id' => self::BEN, 'points' => '6', 'games_played' => '1']];

        $rows = $this->reader()->allTime(Context::createDefaultContext());

        self::assertSame([self::BEN], array_map(static fn (StandingRow $row): string => $row->playerId, $rows));
        [$sql, $params] = $this->queries[0];
        self::assertSame(['played' => 'played'], $params);
        self::assertStringContainsString('`player`.`active` = 1 OR COUNT(`result`.`id`) > 0', $sql);
    }

    public function testEmptyStandingsDoNotQueryPlayers(): void
    {
        self::assertSame([], $this->reader()->forSession(self::SESSION, Context::createDefaultContext()));
        self::assertSame(0, $this->playerSearches);
    }

    public function testInvalidSessionIdIsNotFound(): void
    {
        $this->expectException(FamilyGamesException::class);
        $this->reader()->forSession(substr(self::SESSION, 0, 30), Context::createDefaultContext());
    }

    protected function reader(): StandingsReader
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchAllAssociative')->willReturnCallback(function (string $sql, array $params): array {
            $this->queries[] = [$sql, $params];

            return $this->sums;
        });
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('search')->willReturnCallback(function (Criteria $criteria, Context $context): EntitySearchResult {
            ++$this->playerSearches;
            $this->playerCriteria = $criteria;
            $players = new PlayerCollection([
                $this->player(self::ANNA, 'Anna', 'Anni', 'https://img/anna.png'),
                $this->player(self::BEN, 'Ben', '  '),
                $this->player(self::OPA, 'Opa', null),
            ]);

            return new EntitySearchResult($players->first()?->getApiAlias() ?? 'mucki_fg_player', $players->count(), $players, null, $criteria, $context);
        });

        return new StandingsReader($connection, $repository, new StandingsRanker());
    }

    protected function player(string $id, string $firstName, ?string $nickname, ?string $url = null): PlayerEntity
    {
        $player = new PlayerEntity();
        $player->setId($id);
        $player->setFirstName($firstName);
        $player->setLastName('Test');
        $player->setNickname($nickname);
        if ($url !== null) {
            $media = new MediaEntity();
            $media->setId(Uuid::randomHex());
            $media->setUrl($url);
            $player->setMedia($media);
        }

        return $player;
    }
}
