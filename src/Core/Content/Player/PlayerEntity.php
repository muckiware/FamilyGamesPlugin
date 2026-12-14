<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Core\Content\Player;

use FamilyGamesPlugin\Core\Content\Result\ResultCollection;
use FamilyGamesPlugin\Core\Content\Session\SessionCollection;
use Shopware\Core\Content\Media\MediaEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class PlayerEntity extends Entity
{
    use EntityIdTrait;

    protected string $lastName;
    protected string $firstName;
    protected ?string $nickname = null;
    protected ?\DateTimeInterface $birthday = null;
    protected ?string $mediaId = null;
    protected ?string $gender = null;
    protected bool $active = true;
    protected ?MediaEntity $media = null;
    protected ?SessionCollection $sessions = null;
    protected ?ResultCollection $results = null;

    public function getLastName(): string { return $this->lastName; }
    public function setLastName(string $lastName): void { $this->lastName = $lastName; }
    public function getFirstName(): string { return $this->firstName; }
    public function setFirstName(string $firstName): void { $this->firstName = $firstName; }
    public function getNickname(): ?string { return $this->nickname; }
    public function setNickname(?string $nickname): void { $this->nickname = $nickname; }
    public function getBirthday(): ?\DateTimeInterface { return $this->birthday; }
    public function setBirthday(?\DateTimeInterface $birthday): void { $this->birthday = $birthday; }
    public function getMediaId(): ?string { return $this->mediaId; }
    public function setMediaId(?string $mediaId): void { $this->mediaId = $mediaId; }
    public function getGender(): ?string { return $this->gender; }
    public function setGender(?string $gender): void { $this->gender = $gender; }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): void { $this->active = $active; }
    public function getMedia(): ?MediaEntity { return $this->media; }
    public function setMedia(?MediaEntity $media): void { $this->media = $media; }
    public function getSessions(): ?SessionCollection { return $this->sessions; }
    public function setSessions(SessionCollection $sessions): void { $this->sessions = $sessions; }
    public function getResults(): ?ResultCollection { return $this->results; }
    public function setResults(ResultCollection $results): void { $this->results = $results; }
}
