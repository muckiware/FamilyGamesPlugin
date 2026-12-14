<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Core\Content\SessionGame;

use FamilyGamesPlugin\Core\Content\Game\GameEntity;
use FamilyGamesPlugin\Core\Content\Result\ResultCollection;
use FamilyGamesPlugin\Core\Content\Session\SessionEntity;
use FamilyGamesPlugin\Session\GameStatus;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class SessionGameEntity extends Entity
{
    use EntityIdTrait;

    protected string $sessionId;
    protected string $gameId;
    protected string $status = GameStatus::PLANNED->value;
    protected int $position;
    protected ?SessionEntity $session = null;
    protected ?GameEntity $game = null;
    protected ?ResultCollection $results = null;

    public function getSessionId(): string { return $this->sessionId; }
    public function setSessionId(string $sessionId): void { $this->sessionId = $sessionId; }
    public function getGameId(): string { return $this->gameId; }
    public function setGameId(string $gameId): void { $this->gameId = $gameId; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): void { $this->status = $status; }
    public function getPosition(): int { return $this->position; }
    public function setPosition(int $position): void { $this->position = $position; }
    public function getSession(): ?SessionEntity { return $this->session; }
    public function setSession(?SessionEntity $session): void { $this->session = $session; }
    public function getGame(): ?GameEntity { return $this->game; }
    public function setGame(?GameEntity $game): void { $this->game = $game; }
    public function getResults(): ?ResultCollection { return $this->results; }
    public function setResults(ResultCollection $results): void { $this->results = $results; }
}
