<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Core\Content\Result;

use FamilyGamesPlugin\Core\Content\Player\PlayerEntity;
use FamilyGamesPlugin\Core\Content\SessionGame\SessionGameEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class ResultEntity extends Entity
{
    use EntityIdTrait;

    protected string $sessionGameId;
    protected string $playerId;
    protected int $place;
    protected int $points;
    protected ?SessionGameEntity $sessionGame = null;
    protected ?PlayerEntity $player = null;

    public function getSessionGameId(): string { return $this->sessionGameId; }
    public function setSessionGameId(string $sessionGameId): void { $this->sessionGameId = $sessionGameId; }
    public function getPlayerId(): string { return $this->playerId; }
    public function setPlayerId(string $playerId): void { $this->playerId = $playerId; }
    public function getPlace(): int { return $this->place; }
    public function setPlace(int $place): void { $this->place = $place; }
    public function getPoints(): int { return $this->points; }
    public function setPoints(int $points): void { $this->points = $points; }
    public function getSessionGame(): ?SessionGameEntity { return $this->sessionGame; }
    public function setSessionGame(?SessionGameEntity $sessionGame): void { $this->sessionGame = $sessionGame; }
    public function getPlayer(): ?PlayerEntity { return $this->player; }
    public function setPlayer(?PlayerEntity $player): void { $this->player = $player; }
}
