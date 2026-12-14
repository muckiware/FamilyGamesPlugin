<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Core\Content\Game;

use FamilyGamesPlugin\Core\Content\SessionGame\SessionGameCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class GameEntity extends Entity
{
    use EntityIdTrait;

    protected string $name;
    protected ?string $description = null;
    protected bool $active = true;
    /** @var list<array{place: int, points: int}> */
    protected array $pointsScheme = [];
    protected ?SessionGameCollection $sessionGames = null;

    public function getName(): string { return $this->name; }
    public function setName(string $name): void { $this->name = $name; }
    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): void { $this->description = $description; }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): void { $this->active = $active; }
    /** @return list<array{place: int, points: int}> */
    public function getPointsScheme(): array { return $this->pointsScheme; }
    /** @param list<array{place: int, points: int}> $pointsScheme */
    public function setPointsScheme(array $pointsScheme): void { $this->pointsScheme = $pointsScheme; }
    public function getSessionGames(): ?SessionGameCollection { return $this->sessionGames; }
    public function setSessionGames(SessionGameCollection $sessionGames): void { $this->sessionGames = $sessionGames; }
}
