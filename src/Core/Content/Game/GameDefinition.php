<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Core\Content\Game;

use FamilyGamesPlugin\Core\Content\SessionGame\SessionGameDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\{BoolField, CreatedAtField, IdField, JsonField, LongTextField, OneToManyAssociationField, StringField, UpdatedAtField};
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\{ApiAware, PrimaryKey, Required, RestrictDelete};
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

class GameDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'mucki_fg_game';
    public function getEntityName(): string { return self::ENTITY_NAME; }
    public function getEntityClass(): string { return GameEntity::class; }
    public function getCollectionClass(): string { return GameCollection::class; }
    public function getDefaults(): array { return ['active' => true, 'pointsScheme' => []]; }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required(), new ApiAware()),
            (new StringField('name', 'name'))->addFlags(new Required(), new ApiAware()),
            (new LongTextField('description', 'description'))->addFlags(new ApiAware()),
            (new BoolField('active', 'active'))->addFlags(new Required(), new ApiAware()),
            (new JsonField('points_scheme', 'pointsScheme'))->addFlags(new Required(), new ApiAware()),
            (new OneToManyAssociationField('sessionGames', SessionGameDefinition::class, 'game_id'))->addFlags(new RestrictDelete(), new ApiAware()),
            new CreatedAtField(), new UpdatedAtField(),
        ]);
    }
}
