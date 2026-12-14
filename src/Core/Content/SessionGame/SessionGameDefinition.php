<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Core\Content\SessionGame;

use FamilyGamesPlugin\Core\Content\Game\GameDefinition;
use FamilyGamesPlugin\Core\Content\Result\ResultDefinition;
use FamilyGamesPlugin\Core\Content\Session\SessionDefinition;
use FamilyGamesPlugin\Session\GameStatus;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\{CreatedAtField, FkField, IdField, IntField, ManyToOneAssociationField, OneToManyAssociationField, StringField, UpdatedAtField};
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\{ApiAware, CascadeDelete, PrimaryKey, Required};
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

class SessionGameDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'mucki_fg_session_game';
    public function getEntityName(): string { return self::ENTITY_NAME; }
    public function getEntityClass(): string { return SessionGameEntity::class; }
    public function getCollectionClass(): string { return SessionGameCollection::class; }
    public function getDefaults(): array { return ['status' => GameStatus::PLANNED->value]; }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required(), new ApiAware()),
            (new FkField('session_id', 'sessionId', SessionDefinition::class))->addFlags(new Required(), new ApiAware()),
            (new FkField('game_id', 'gameId', GameDefinition::class))->addFlags(new Required(), new ApiAware()),
            (new StringField('status', 'status', 16))->addFlags(new Required(), new ApiAware()),
            (new IntField('position', 'position'))->addFlags(new Required(), new ApiAware()),
            (new ManyToOneAssociationField('session', 'session_id', SessionDefinition::class, 'id', false))->addFlags(new ApiAware()),
            (new ManyToOneAssociationField('game', 'game_id', GameDefinition::class, 'id', false))->addFlags(new ApiAware()),
            (new OneToManyAssociationField('results', ResultDefinition::class, 'session_game_id'))->addFlags(new CascadeDelete(), new ApiAware()),
            new CreatedAtField(), new UpdatedAtField(),
        ]);
    }
}
