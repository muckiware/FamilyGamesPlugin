<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Core\Content\Session\Aggregate;

use FamilyGamesPlugin\Core\Content\Player\PlayerDefinition;
use FamilyGamesPlugin\Core\Content\Session\SessionDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\MappingEntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\{CreatedAtField, FkField, ManyToOneAssociationField, UpdatedAtField};
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\{ApiAware, PrimaryKey, Required};
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

class SessionPlayerDefinition extends MappingEntityDefinition
{
    public const ENTITY_NAME = 'mucki_fg_session_player';
    public function getEntityName(): string { return self::ENTITY_NAME; }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new FkField('session_id', 'sessionId', SessionDefinition::class))->addFlags(new PrimaryKey(), new Required(), new ApiAware()),
            (new FkField('player_id', 'playerId', PlayerDefinition::class))->addFlags(new PrimaryKey(), new Required(), new ApiAware()),
            (new ManyToOneAssociationField('session', 'session_id', SessionDefinition::class, 'id', false))->addFlags(new ApiAware()),
            (new ManyToOneAssociationField('player', 'player_id', PlayerDefinition::class, 'id', false))->addFlags(new ApiAware()),
            new CreatedAtField(), new UpdatedAtField(),
        ]);
    }
}
