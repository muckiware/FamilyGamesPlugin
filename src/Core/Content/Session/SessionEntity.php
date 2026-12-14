<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Core\Content\Session;

use FamilyGamesPlugin\Core\Content\Player\PlayerCollection;
use FamilyGamesPlugin\Core\Content\SessionGame\SessionGameCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class SessionEntity extends Entity
{
    use EntityIdTrait;

    protected \DateTimeInterface $startDate;
    protected ?string $title = null;
    protected ?PlayerCollection $players = null;
    protected ?SessionGameCollection $sessionGames = null;

    public function getStartDate(): \DateTimeInterface { return $this->startDate; }
    public function setStartDate(\DateTimeInterface $startDate): void { $this->startDate = $startDate; }
    public function getTitle(): ?string { return $this->title; }
    public function setTitle(?string $title): void { $this->title = $title; }
    public function getPlayers(): ?PlayerCollection { return $this->players; }
    public function setPlayers(PlayerCollection $players): void { $this->players = $players; }
    public function getSessionGames(): ?SessionGameCollection { return $this->sessionGames; }
    public function setSessionGames(SessionGameCollection $sessionGames): void { $this->sessionGames = $sessionGames; }
}
