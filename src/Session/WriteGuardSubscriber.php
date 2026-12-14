<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Session;

use FamilyGamesPlugin\Core\Content\Game\GameDefinition;
use FamilyGamesPlugin\Core\Content\Session\Aggregate\SessionPlayerDefinition;
use FamilyGamesPlugin\Core\Content\Session\SessionDefinition;
use FamilyGamesPlugin\Core\Content\SessionGame\SessionGameDefinition;
use FamilyGamesPlugin\Scoring\InvalidPointsSchemeException;
use FamilyGamesPlugin\Scoring\PointsScheme;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\DeleteCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\InsertCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\UpdateCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\WriteCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Validation\PreWriteValidationEvent;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Framework\Validation\WriteConstraintViolationException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * DAL write guards:
 * - participant mappings and session games with results must not be deleted individually. The DAL emits
 *   (cascade) delete commands for these children when a session or player is deleted; only children whose
 *   session is deleted in the same command batch are exempt. Player deletions are checked like individual
 *   deletions (a player without results may go; with results RestrictDelete blocks anyway).
 * - every game insert/update carrying points_scheme is validated with PointsScheme::fromArray, including
 *   games written nested through other entities (all commands of the batch are inspected).
 */
class WriteGuardSubscriber implements EventSubscriberInterface
{
    public const VIOLATION_HAS_RESULTS = 'FAMILY_GAMES_HAS_RESULTS';
    public const VIOLATION_INVALID_POINTS_SCHEME = 'FAMILY_GAMES_INVALID_POINTS_SCHEME';

    public function __construct(protected readonly ResultLookupInterface $resultLookup) {}

    public static function getSubscribedEvents(): array
    {
        return [PreWriteValidationEvent::class => 'validate'];
    }

    public function validate(PreWriteValidationEvent $event): void
    {
        $deletedSessionIds = $this->deletedSessionIds($event);
        foreach ($event->getCommands() as $command) {
            $violation = match (true) {
                $command instanceof DeleteCommand => $this->checkDelete($command, $deletedSessionIds),
                $command instanceof InsertCommand, $command instanceof UpdateCommand => $this->checkGameWrite($command),
                default => null,
            };
            if ($violation !== null) {
                $event->getExceptions()->add(
                    new WriteConstraintViolationException(new ConstraintViolationList([$violation]), $command->getPath()),
                );
            }
        }
    }

    /** @return array<string, true> */
    protected function deletedSessionIds(PreWriteValidationEvent $event): array
    {
        $ids = [];
        foreach ($event->getDeletedPrimaryKeys(SessionDefinition::ENTITY_NAME) as $primaryKey) {
            $ids[$this->hex($primaryKey['id'] ?? '')] = true;
        }

        return $ids;
    }

    /** @param array<string, true> $deletedSessionIds */
    protected function checkDelete(DeleteCommand $command, array $deletedSessionIds): ?ConstraintViolation
    {
        $primaryKey = $command->getPrimaryKey();
        if ($command->getEntityName() === SessionPlayerDefinition::ENTITY_NAME) {
            $sessionId = $this->hex($primaryKey['session_id'] ?? '');
            if (isset($deletedSessionIds[$sessionId])) {
                return null;
            }
            $hasResults = $this->resultLookup->hasResultsForParticipant($sessionId, $this->hex($primaryKey['player_id'] ?? ''));

            return $hasResults ? $this->hasResultsViolation('/players') : null;
        }
        if ($command->getEntityName() === SessionGameDefinition::ENTITY_NAME) {
            $sessionGameId = $this->hex($primaryKey['id'] ?? '');
            $sessionId = $this->resultLookup->findSessionIdOfSessionGame($sessionGameId);
            if ($sessionId !== null && isset($deletedSessionIds[$sessionId])) {
                return null;
            }

            return $this->resultLookup->hasResultsForSessionGame($sessionGameId) ? $this->hasResultsViolation('/sessionGames') : null;
        }

        return null;
    }

    protected function checkGameWrite(WriteCommand $command): ?ConstraintViolation
    {
        if ($command->getEntityName() !== GameDefinition::ENTITY_NAME || !$command->hasField('points_scheme')) {
            return null;
        }
        $storageValue = $command->getPayload()['points_scheme'];
        try {
            $decoded = is_string($storageValue) ? json_decode($storageValue, true, 512, \JSON_THROW_ON_ERROR) : null;
            if (!is_array($decoded)) {
                throw new InvalidPointsSchemeException('The points scheme must be a JSON list.');
            }
            PointsScheme::fromArray($decoded);
        } catch (\JsonException|InvalidPointsSchemeException) {
            return new ConstraintViolation(
                'Ungültiges Punkteschema: Plätze müssen lückenlos ab 1 nummeriert sein, Punkte ganze Zahlen ≥ 0.',
                null, [], null, '/pointsScheme', $storageValue, null, self::VIOLATION_INVALID_POINTS_SCHEME,
            );
        }

        return null;
    }

    protected function hasResultsViolation(string $propertyPath): ConstraintViolation
    {
        $message = FamilyGamesException::hasResults()->getMessage();

        return new ConstraintViolation($message, $message, [], null, $propertyPath, null, null, self::VIOLATION_HAS_RESULTS);
    }

    protected function hex(string $bytes): string
    {
        return strlen($bytes) === 16 ? Uuid::fromBytesToHex($bytes) : '';
    }
}
