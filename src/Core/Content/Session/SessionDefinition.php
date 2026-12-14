<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Core\Content\Session;

use FamilyGamesPlugin\Core\Content\Player\PlayerDefinition;
use FamilyGamesPlugin\Core\Content\Session\Aggregate\SessionPlayerDefinition;
use FamilyGamesPlugin\Core\Content\SessionGame\SessionGameDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\{CreatedAtField, DateField, IdField, ManyToManyAssociationField, OneToManyAssociationField, StringField, UpdatedAtField};
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\{ApiAware, CascadeDelete, PrimaryKey, Required};
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

class SessionDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'mucki_fg_session';
    public function getEntityName(): string { return self::ENTITY_NAME; }
    public function getEntityClass(): string { return SessionEntity::class; }
    public function getCollectionClass(): string { return SessionCollection::class; }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required(), new ApiAware()),
            (new DateField('start_date', 'startDate'))->addFlags(new Required(), new ApiAware()),
            (new StringField('title', 'title'))->addFlags(new ApiAware()),
            (new ManyToManyAssociationField('players', PlayerDefinition::class, SessionPlayerDefinition::class, 'session_id', 'player_id'))->addFlags(new CascadeDelete(), new ApiAware()),
            (new OneToManyAssociationField('sessionGames', SessionGameDefinition::class, 'session_id'))->addFlags(new CascadeDelete(), new ApiAware()),
            new CreatedAtField(), new UpdatedAtField(),
        ]);
    }
}
