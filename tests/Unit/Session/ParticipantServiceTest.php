<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Tests\Unit\Session;

use Doctrine\DBAL\Connection;
use FamilyGamesPlugin\Core\Content\Player\PlayerCollection;
use FamilyGamesPlugin\Core\Content\Player\PlayerEntity;
use FamilyGamesPlugin\Session\FamilyGamesException;
use FamilyGamesPlugin\Session\ParticipantService;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\NotFilter;
use Shopware\Core\Framework\Uuid\Uuid;

class ParticipantServiceTest extends TestCase
{
    protected const SESSION = '0190a0b0c0d0e0f00000000000000001';
    protected const ANNA = '0190a0b0c0d0e0f000000000000000a1';
    protected const BEN = '0190a0b0c0d0e0f000000000000000b2';
    protected const CARL = '0190a0b0c0d0e0f000000000000000c3';
    protected const DORA = '0190a0b0c0d0e0f000000000000000d4';

    /** @var list<string> */
    protected array $log = [];
    /** @var list<array{string, array<string, mixed>}> */
    protected array $queries = [];
    protected bool $sessionExists = true;
    /** @var list<string> */
    protected array $participantIds = [];
    protected PlayerCollection $players;
    /** @var list<array<int, array<string, mixed>>> */
    protected array $created = [];
    /** @var list<Context> */
    protected array $writeContexts = [];
    protected ?Criteria $searchCriteria = null;
    protected Context $context;

    protected function setUp(): void
    {
        $this->context = Context::createDefaultContext();
        $this->players = new PlayerCollection();
    }

    public function testAddParticipantLocksSessionRechecksAndCreatesMapping(): void
    {
        $this->givenPlayer(self::ANNA, 'Anna');

        $this->service()->addParticipant(strtoupper(self::SESSION), self::ANNA, $this->context);

        self::assertSame([[['sessionId' => self::SESSION, 'playerId' => self::ANNA]]], $this->created);
        self::assertSame([$this->context], $this->writeContexts);
        self::assertSame(['begin', 'lockSession', 'loadPlayer', 'checkMapping', 'create', 'commit'], $this->log);
        self::assertStringContainsString('FOR UPDATE', $this->queries[0][0]);
        self::assertSame(['id' => Uuid::fromHexToBytes(self::SESSION)], $this->queries[0][1]);
        self::assertStringContainsString('FOR UPDATE', $this->queries[1][0]);
        self::assertSame(
            ['sessionId' => Uuid::fromHexToBytes(self::SESSION), 'playerId' => Uuid::fromHexToBytes(self::ANNA)],
            $this->queries[1][1],
        );
        self::assertSame([self::ANNA], $this->searchCriteria?->getIds());
    }

    public function testAddParticipantRejectsInactivePlayer(): void
    {
        $this->givenPlayer(self::ANNA, 'Anna', active: false);

        $this->assertRejected(FamilyGamesException::PLAYER_NOT_SELECTABLE, self::SESSION, self::ANNA);
    }

    public function testAddParticipantRejectsExistingParticipant(): void
    {
        $this->givenPlayer(self::ANNA, 'Anna');
        $this->participantIds = [self::ANNA];

        $this->assertRejected(FamilyGamesException::PLAYER_NOT_SELECTABLE, self::SESSION, self::ANNA);
    }

    public function testAddParticipantRejectsUnknownPlayer(): void
    {
        $this->assertRejected(FamilyGamesException::PLAYER_NOT_SELECTABLE, self::SESSION, self::ANNA);
    }

    public function testAddParticipantRejectsUnknownSession(): void
    {
        $this->givenPlayer(self::ANNA, 'Anna');
        $this->sessionExists = false;

        $this->assertRejected(FamilyGamesException::NOT_FOUND, self::SESSION, self::ANNA);
        self::assertSame(['begin', 'lockSession'], $this->log);
    }

    public function testAddParticipantRejectsInvalidIdsWithoutQuery(): void
    {
        $this->givenPlayer(self::ANNA, 'Anna');

        $this->assertRejected(FamilyGamesException::NOT_FOUND, 'nope', self::ANNA);
        $this->assertRejected(FamilyGamesException::PLAYER_NOT_SELECTABLE, self::SESSION, substr(self::ANNA, 0, 30));
        self::assertSame([], $this->queries);
    }

    public function testSelectablePlayersAreActiveNonParticipantsSortedByDisplayName(): void
    {
        $this->givenPlayer(self::ANNA, 'Zoe', nickname: 'ännchen');
        $this->givenPlayer(self::BEN, 'Ben', nickname: '');
        $this->givenPlayer(self::CARL, 'carl');
        $this->givenPlayer(self::DORA, 'Dora', nickname: 'Oma');
        $this->participantIds = ['0190a0b0c0d0e0f000000000000000e5'];

        $selectable = $this->service()->selectablePlayers(self::SESSION, $this->context);

        self::assertSame([self::BEN, self::CARL, self::DORA, self::ANNA], array_values($selectable->getIds()));
        $filters = $this->searchCriteria?->getFilters() ?? [];
        self::assertCount(2, $filters);
        self::assertInstanceOf(EqualsFilter::class, $filters[0]);
        self::assertSame(['active', true], [$filters[0]->getField(), $filters[0]->getValue()]);
        self::assertInstanceOf(NotFilter::class, $filters[1]);
        $excluded = $filters[1]->getQueries()[0];
        self::assertInstanceOf(EqualsAnyFilter::class, $excluded);
        self::assertSame(['0190a0b0c0d0e0f000000000000000e5'], $excluded->getValue());
        self::assertSame(['id' => Uuid::fromHexToBytes(self::SESSION)], end($this->queries)[1]);
    }

    public function testSelectablePlayersWithoutParticipantsOnlyFiltersActive(): void
    {
        $this->givenPlayer(self::ANNA, 'Anna');

        $selectable = $this->service()->selectablePlayers(self::SESSION, $this->context);

        self::assertSame([self::ANNA], array_values($selectable->getIds()));
        self::assertCount(1, $this->searchCriteria?->getFilters() ?? []);
    }

    public function testSelectablePlayersRejectsUnknownOrInvalidSession(): void
    {
        $this->sessionExists = false;
        foreach ([self::SESSION, 'invalid'] as $sessionId) {
            try {
                $this->service()->selectablePlayers($sessionId, $this->context);
                self::fail('Expected not found');
            } catch (FamilyGamesException $exception) {
                self::assertSame(FamilyGamesException::NOT_FOUND, $exception->getErrorCode());
            }
        }
    }

    protected function assertRejected(string $errorCode, string $sessionId, string $playerId): void
    {
        try {
            $this->service()->addParticipant($sessionId, $playerId, $this->context);
            self::fail('Expected FamilyGamesException ' . $errorCode);
        } catch (FamilyGamesException $exception) {
            self::assertSame($errorCode, $exception->getErrorCode());
        }
        self::assertSame([], $this->created);
        self::assertNotContains('commit', $this->log);
    }

    protected function givenPlayer(string $id, string $firstName, bool $active = true, ?string $nickname = null): void
    {
        $player = new PlayerEntity();
        $player->setId($id);
        $player->setFirstName($firstName);
        $player->setLastName('Test');
        $player->setNickname($nickname);
        $player->setActive($active);
        $this->players->add($player);
    }

    protected function service(): ParticipantService
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('transactional')->willReturnCallback(function (\Closure $callback) use ($connection): mixed {
            $this->log[] = 'begin';
            $result = $callback($connection);
            $this->log[] = 'commit';

            return $result;
        });
        $connection->method('fetchOne')->willReturnCallback(function (string $sql, array $params): mixed {
            $this->queries[] = [$sql, $params];
            if (str_contains($sql, 'mucki_fg_session_player')) {
                $this->log[] = 'checkMapping';

                return in_array(Uuid::fromBytesToHex($params['playerId']), $this->participantIds, true) ? 1 : false;
            }
            $this->log[] = str_contains($sql, 'FOR UPDATE') ? 'lockSession' : 'checkSession';

            return $this->sessionExists ? 1 : false;
        });
        $connection->method('fetchFirstColumn')->willReturnCallback(function (string $sql, array $params): array {
            $this->queries[] = [$sql, $params];

            return $this->participantIds;
        });

        return new ParticipantService($connection, $this->playerRepository(), $this->sessionPlayerRepository());
    }

    protected function playerRepository(): EntityRepository
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('search')->willReturnCallback(function (Criteria $criteria, Context $context): EntitySearchResult {
            $this->log[] = 'loadPlayer';
            $this->searchCriteria = $criteria;
            $ids = $criteria->getIds();
            $players = $this->players->filter(
                static fn (PlayerEntity $player): bool => $ids === [] || in_array($player->getId(), $ids, true),
            );

            return new EntitySearchResult(
                $players->first()?->getApiAlias() ?? 'mucki_fg_player',
                $players->count(), $players, null, $criteria, $context,
            );
        });

        return $repository;
    }

    protected function sessionPlayerRepository(): EntityRepository
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('create')->willReturnCallback(function (array $data, Context $context): EntityWrittenContainerEvent {
            $this->log[] = 'create';
            $this->created[] = $data;
            $this->writeContexts[] = $context;

            return EntityWrittenContainerEvent::createWithWrittenEvents([], $context, []);
        });

        return $repository;
    }
}
