<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Core\Content\Result;

use FamilyGamesPlugin\Core\Content\Player\PlayerDefinition;
use FamilyGamesPlugin\Core\Content\SessionGame\SessionGameDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\{CreatedAtField, FkField, IdField, IntField, ManyToOneAssociationField, UpdatedAtField};
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\{ApiAware, PrimaryKey, Required};
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

class ResultDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'mucki_fg_result';
    public function getEntityName(): string { return self::ENTITY_NAME; }
    public function getEntityClass(): string { return ResultEntity::class; }
    public function getCollectionClass(): string { return ResultCollection::class; }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required(), new ApiAware()),
            (new FkField('session_game_id', 'sessionGameId', SessionGameDefinition::class))->addFlags(new Required(), new ApiAware()),
            (new FkField('player_id', 'playerId', PlayerDefinition::class))->addFlags(new Required(), new ApiAware()),
            (new IntField('place', 'place'))->addFlags(new Required(), new ApiAware()),
            (new IntField('points', 'points'))->addFlags(new Required(), new ApiAware()),
            (new ManyToOneAssociationField('sessionGame', 'session_game_id', SessionGameDefinition::class, 'id', false))->addFlags(new ApiAware()),
            (new ManyToOneAssociationField('player', 'player_id', PlayerDefinition::class, 'id', false))->addFlags(new ApiAware()),
            new CreatedAtField(), new UpdatedAtField(),
        ]);
    }
}
