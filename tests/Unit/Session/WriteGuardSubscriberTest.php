<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Tests\Unit\Session;

use FamilyGamesPlugin\Core\Content\Game\GameDefinition;
use FamilyGamesPlugin\Core\Content\Player\PlayerDefinition;
use FamilyGamesPlugin\Core\Content\Result\ResultDefinition;
use FamilyGamesPlugin\Core\Content\Session\Aggregate\SessionPlayerDefinition;
use FamilyGamesPlugin\Core\Content\Session\SessionDefinition;
use FamilyGamesPlugin\Core\Content\SessionGame\SessionGameDefinition;
use FamilyGamesPlugin\Session\ResultLookupInterface;
use FamilyGamesPlugin\Session\WriteGuardSubscriber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Content\Media\MediaDefinition;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\DefinitionInstanceRegistry;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\CascadeDeleteCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\DeleteCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\InsertCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\UpdateCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\WriteCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\EntityExistence;
use Shopware\Core\Framework\DataAbstractionLayer\Write\EntityWriteGatewayInterface;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Validation\PreWriteValidationEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Write\WriteContext;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Framework\Validation\WriteConstraintViolationException;
use Shopware\Core\Test\Stub\DataAbstractionLayer\StaticDefinitionInstanceRegistry;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class WriteGuardSubscriberTest extends TestCase
{
    protected const SESSION = '0190a0b0c0d0e0f00000000000000001';
    protected const OTHER_SESSION = '0190a0b0c0d0e0f00000000000000002';
    protected const SESSION_GAME = '0190a0b0c0d0e0f00000000000000003';
    protected const PLAYER = '0190a0b0c0d0e0f000000000000000a1';
    protected const GAME = '0190a0b0c0d0e0f000000000000000ff';

    protected DefinitionInstanceRegistry $registry;

    protected function setUp(): void
    {
        $this->registry = new StaticDefinitionInstanceRegistry(
            [PlayerDefinition::class, GameDefinition::class, SessionDefinition::class, SessionPlayerDefinition::class,
                SessionGameDefinition::class, ResultDefinition::class, MediaDefinition::class],
            $this->createMock(ValidatorInterface::class),
            $this->createMock(EntityWriteGatewayInterface::class),
        );
    }

    public function testSubscribesToPreWriteValidation(): void
    {
        self::assertSame([PreWriteValidationEvent::class => 'validate'], WriteGuardSubscriber::getSubscribedEvents());
    }

    public function testGuardBlocksParticipantDeletionWithResults(): void
    {
        $lookup = $this->lookup(participantResults: [self::SESSION . self::PLAYER]);

        $codes = $this->validate($lookup, [$this->mappingDelete(self::SESSION)]);

        self::assertSame([WriteGuardSubscriber::VIOLATION_HAS_RESULTS], $codes);
        self::assertSame([[self::SESSION, self::PLAYER]], $lookup->participantCalls);
    }

    public function testGuardAllowsParticipantDeletionWithoutResults(): void
    {
        self::assertSame([], $this->validate($this->lookup(), [$this->mappingDelete(self::SESSION)]));
    }

    public function testGuardAllowsPlayerDeletionCascadeWithoutResults(): void
    {
        $commands = [
            $this->delete(PlayerDefinition::class, ['id' => self::PLAYER]),
            $this->mappingDelete(self::SESSION, cascade: true),
        ];

        self::assertSame([], $this->validate($this->lookup(), $commands));
    }

    public function testGuardBlocksCascadedMappingDeleteWhenPlayerHasResults(): void
    {
        $commands = [
            $this->delete(PlayerDefinition::class, ['id' => self::PLAYER]),
            $this->mappingDelete(self::SESSION, cascade: true),
        ];

        $codes = $this->validate($this->lookup(participantResults: [self::SESSION . self::PLAYER]), $commands);

        self::assertSame([WriteGuardSubscriber::VIOLATION_HAS_RESULTS], $codes);
    }

    public function testGuardBlocksSessionGameDeletionWithResults(): void
    {
        $lookup = $this->lookup(sessionGameResults: [self::SESSION_GAME], sessionOfGame: self::SESSION);

        $codes = $this->validate($lookup, [$this->delete(SessionGameDefinition::class, ['id' => self::SESSION_GAME])]);

        self::assertSame([WriteGuardSubscriber::VIOLATION_HAS_RESULTS], $codes);
    }

    public function testGuardAllowsSessionGameDeletionWithoutResults(): void
    {
        $lookup = $this->lookup(sessionOfGame: self::SESSION);

        self::assertSame([], $this->validate($lookup, [$this->delete(SessionGameDefinition::class, ['id' => self::SESSION_GAME])]));
    }

    public function testSessionDeletionCascadeIsAllowedEvenWithResults(): void
    {
        $lookup = $this->lookup(
            participantResults: [self::SESSION . self::PLAYER],
            sessionGameResults: [self::SESSION_GAME],
            sessionOfGame: self::SESSION,
        );
        $commands = [
            $this->delete(SessionDefinition::class, ['id' => self::SESSION]),
            $this->mappingDelete(self::SESSION, cascade: true),
            $this->delete(SessionGameDefinition::class, ['id' => self::SESSION_GAME], cascade: true),
            $this->delete(ResultDefinition::class, ['id' => Uuid::randomHex()], cascade: true),
        ];

        self::assertSame([], $this->validate($lookup, $commands));
        self::assertSame([], $lookup->participantCalls);
    }

    public function testDeletionOfAnotherSessionDoesNotCoverChildDeletion(): void
    {
        $lookup = $this->lookup(
            participantResults: [self::SESSION . self::PLAYER],
            sessionGameResults: [self::SESSION_GAME],
            sessionOfGame: self::SESSION,
        );
        $commands = [
            $this->delete(SessionDefinition::class, ['id' => self::OTHER_SESSION]),
            $this->mappingDelete(self::SESSION),
            $this->delete(SessionGameDefinition::class, ['id' => self::SESSION_GAME]),
        ];

        self::assertSame(
            [WriteGuardSubscriber::VIOLATION_HAS_RESULTS, WriteGuardSubscriber::VIOLATION_HAS_RESULTS],
            $this->validate($lookup, $commands),
        );
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidSchemePayloads(): iterable
    {
        yield 'gap' => [json_encode([['place' => 1, 'points' => 7], ['place' => 3, 'points' => 5]])];
        yield 'negative' => [json_encode([['place' => 1, 'points' => -1]])];
        yield 'string points' => [json_encode([['place' => 1, 'points' => '7']])];
        yield 'missing points' => [json_encode([['place' => 1]])];
        yield 'object instead of list' => [json_encode(['a' => ['place' => 1, 'points' => 1]])];
        yield 'scalar json' => ['5'];
        yield 'malformed json' => ['[{"place":1,'];
        yield 'null' => [null];
        yield 'non-string storage value' => [[['place' => 1, 'points' => 1]]];
    }

    #[DataProvider('invalidSchemePayloads')]
    public function testGuardRejectsInvalidPointsScheme(mixed $storageValue): void
    {
        foreach ([InsertCommand::class, UpdateCommand::class] as $commandClass) {
            $codes = $this->validate($this->lookup(), [$this->gameWrite($commandClass, $storageValue)]);
            self::assertSame([WriteGuardSubscriber::VIOLATION_INVALID_POINTS_SCHEME], $codes, $commandClass);
        }
    }

    public function testGuardAcceptsValidAndEmptySchemesAndIgnoresOtherFields(): void
    {
        $commands = [
            $this->gameWrite(InsertCommand::class, json_encode([['place' => 1, 'points' => 7], ['place' => 2, 'points' => 0]])),
            $this->gameWrite(UpdateCommand::class, '[]'),
            new UpdateCommand($this->registry->getByEntityName('mucki_fg_game'), ['name' => 'x'], ['id' => Uuid::fromHexToBytes(self::GAME)], $this->existence('mucki_fg_game'), '/0'),
        ];

        self::assertSame([], $this->validate($this->lookup(), $commands));
    }

    /**
     * @param list<WriteCommand> $commands
     * @return list<string|null> violation codes
     */
    protected function validate(ResultLookupInterface $lookup, array $commands): array
    {
        $writeContext = WriteContext::createFromContext(Context::createDefaultContext());
        $event = new PreWriteValidationEvent($writeContext, $commands);
        (new WriteGuardSubscriber($lookup))->validate($event);

        $codes = [];
        foreach ($event->getExceptions()->getExceptions() as $exception) {
            self::assertInstanceOf(WriteConstraintViolationException::class, $exception);
            foreach ($exception->getViolations() as $violation) {
                $codes[] = $violation->getCode();
            }
        }

        return $codes;
    }

    protected function mappingDelete(string $sessionId, bool $cascade = false): DeleteCommand
    {
        return $this->delete(SessionPlayerDefinition::class, ['session_id' => $sessionId, 'player_id' => self::PLAYER], $cascade);
    }

    /**
     * @param class-string $definitionClass
     * @param array<string, string> $hexKey
     */
    protected function delete(string $definitionClass, array $hexKey, bool $cascade = false): DeleteCommand
    {
        $definition = $this->registry->get($definitionClass);
        $primaryKey = array_map(static fn (string $hex): string => Uuid::fromHexToBytes($hex), $hexKey);
        $existence = $this->existence($definition->getEntityName());

        return $cascade
            ? new CascadeDeleteCommand($definition, $primaryKey, $existence)
            : new DeleteCommand($definition, $primaryKey, $existence);
    }

    /** @param class-string<InsertCommand|UpdateCommand> $commandClass */
    protected function gameWrite(string $commandClass, mixed $storageValue): WriteCommand
    {
        return new $commandClass(
            $this->registry->getByEntityName('mucki_fg_game'),
            ['id' => Uuid::fromHexToBytes(self::GAME), 'points_scheme' => $storageValue],
            ['id' => Uuid::fromHexToBytes(self::GAME)],
            $this->existence('mucki_fg_game'),
            '/0',
        );
    }

    protected function existence(string $entity): EntityExistence
    {
        return new EntityExistence($entity, [], true, false, false, []);
    }

    /**
     * @param list<string> $participantResults concatenated session+player ids having results
     * @param list<string> $sessionGameResults
     */
    protected function lookup(
        array $participantResults = [],
        array $sessionGameResults = [],
        ?string $sessionOfGame = null,
    ): FakeResultLookup {
        return new FakeResultLookup($participantResults, $sessionGameResults, $sessionOfGame);
    }
}

class FakeResultLookup implements ResultLookupInterface
{
    /** @var list<array{string, string}> */
    public array $participantCalls = [];

    /**
     * @param list<string> $participantResults
     * @param list<string> $sessionGameResults
     */
    public function __construct(
        protected readonly array $participantResults,
        protected readonly array $sessionGameResults,
        protected readonly ?string $sessionOfGame,
    ) {}

    public function hasResultsForParticipant(string $sessionId, string $playerId): bool
    {
        $this->participantCalls[] = [$sessionId, $playerId];

        return in_array($sessionId . $playerId, $this->participantResults, true);
    }

    public function hasResultsForSessionGame(string $sessionGameId): bool
    {
        return in_array($sessionGameId, $this->sessionGameResults, true);
    }

    public function findSessionIdOfSessionGame(string $sessionGameId): ?string
    {
        return $this->sessionOfGame;
    }
}
