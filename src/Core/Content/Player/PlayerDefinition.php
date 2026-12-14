<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Core\Content\Player;

use FamilyGamesPlugin\Core\Content\Result\ResultDefinition;
use FamilyGamesPlugin\Core\Content\Session\Aggregate\SessionPlayerDefinition;
use FamilyGamesPlugin\Core\Content\Session\SessionDefinition;
use Shopware\Core\Content\Media\MediaDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\{BoolField, CreatedAtField, DateField, FkField, IdField, ManyToManyAssociationField, ManyToOneAssociationField, OneToManyAssociationField, StringField, UpdatedAtField};
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\{ApiAware, CascadeDelete, PrimaryKey, Required, RestrictDelete};
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

class PlayerDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'mucki_fg_player';
    public function getEntityName(): string { return self::ENTITY_NAME; }
    public function getEntityClass(): string { return PlayerEntity::class; }
    public function getCollectionClass(): string { return PlayerCollection::class; }
    public function getDefaults(): array { return ['active' => true]; }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required(), new ApiAware()),
            (new StringField('last_name', 'lastName'))->addFlags(new Required(), new ApiAware()),
            (new StringField('first_name', 'firstName'))->addFlags(new Required(), new ApiAware()),
            (new StringField('nickname', 'nickname'))->addFlags(new ApiAware()),
            (new DateField('birthday', 'birthday'))->addFlags(new ApiAware()),
            (new FkField('media_id', 'mediaId', MediaDefinition::class))->addFlags(new ApiAware()),
            (new StringField('gender', 'gender', 16))->addFlags(new ApiAware()),
            (new BoolField('active', 'active'))->addFlags(new Required(), new ApiAware()),
            (new ManyToOneAssociationField('media', 'media_id', MediaDefinition::class, 'id', false))->addFlags(new ApiAware()),
            (new ManyToManyAssociationField('sessions', SessionDefinition::class, SessionPlayerDefinition::class, 'player_id', 'session_id'))->addFlags(new CascadeDelete(), new ApiAware()),
            (new OneToManyAssociationField('results', ResultDefinition::class, 'player_id'))->addFlags(new RestrictDelete(), new ApiAware()),
            new CreatedAtField(), new UpdatedAtField(),
        ]);
    }
}
