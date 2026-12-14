<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Session;

/**
 * Domain error of the family games services. Messages are German because they are shown in the frontend.
 */
class FamilyGamesException extends \RuntimeException
{
    public const NOT_FOUND = 'FAMILY_GAMES_NOT_FOUND';
    public const NOT_PARTICIPANT = 'FAMILY_GAMES_NOT_PARTICIPANT';
    public const INVALID_PLACE = 'FAMILY_GAMES_INVALID_PLACE';
    public const TRANSITION_NOT_ALLOWED = 'FAMILY_GAMES_TRANSITION_NOT_ALLOWED';
    public const PLAYER_NOT_SELECTABLE = 'FAMILY_GAMES_PLAYER_NOT_SELECTABLE';
    public const HAS_RESULTS = 'FAMILY_GAMES_HAS_RESULTS';

    protected const STATUS_LABELS = ['planned' => 'Geplant', 'running' => 'Läuft', 'played' => 'Gespielt'];
    protected const ACTION_LABELS = ['start' => 'Starten', 'stop' => 'Beenden'];

    public function __construct(string $message, protected readonly string $errorCode)
    {
        parent::__construct($message);
    }

    public static function notFound(): self
    {
        return new self('Die Session oder das Spiel wurde nicht gefunden.', self::NOT_FOUND);
    }

    public static function notParticipant(string $playerId): self
    {
        return new self(
            sprintf('Der Spieler „%s“ nimmt nicht an dieser Session teil.', $playerId),
            self::NOT_PARTICIPANT,
        );
    }

    /** $place is 0 when the submitted value was not an integer at all. */
    public static function invalidPlace(int $place, int $max): self
    {
        $prefix = $place === 0 ? 'Ungültige Platzierung.' : sprintf('Ungültige Platzierung %d.', $place);

        return new self(sprintf('%s Erlaubt sind die Plätze 1 bis %d.', $prefix, $max), self::INVALID_PLACE);
    }

    public static function transitionNotAllowed(string $from, string $action): self
    {
        return new self(
            sprintf(
                'Die Aktion „%s“ ist im Status „%s“ nicht möglich.',
                self::ACTION_LABELS[$action] ?? $action,
                self::STATUS_LABELS[$from] ?? $from,
            ),
            self::TRANSITION_NOT_ALLOWED,
        );
    }

    public static function playerNotSelectable(string $playerId): self
    {
        return new self(
            sprintf('Der Spieler „%s“ kann dieser Session nicht hinzugefügt werden.', $playerId),
            self::PLAYER_NOT_SELECTABLE,
        );
    }

    public static function hasResults(): self
    {
        return new self(
            'Es sind bereits Ergebnisse eingetragen. Bitte zuerst die Ergebnisse entfernen.',
            self::HAS_RESULTS,
        );
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }
}
