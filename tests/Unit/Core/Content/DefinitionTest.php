<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Tests\Unit\Core\Content;

use FamilyGamesPlugin\Core\Content\Player\PlayerDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\ApiAware;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\RestrictDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\WriteProtected;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use PHPUnit\Framework\TestCase;

class DefinitionTest extends TestCase
{
    public function testPlayer(): void
    {
        $definition = new PlayerDefinition();
        $fields = $this->fields($definition);
        self::assertSame('mucki_fg_player', $definition->getEntityName());
        self::assertSame(['active' => true], $definition->getDefaults());
        self::assertTrue($fields->get('id')->is(PrimaryKey::class));
        foreach (['lastName', 'firstName'] as $name) {
            self::assertTrue($fields->get($name)->is(Required::class));
        }
        self::assertInstanceOf(DateField::class, $fields->get('birthday'));
        self::assertTrue($fields->get('results')->is(RestrictDelete::class));
        $this->assertEntityContract($definition, $fields);
        self::assertTrue((new \FamilyGamesPlugin\Core\Content\Player\PlayerEntity())->isActive());
    }

    public function testGame(): void
    {
        $definition = new \FamilyGamesPlugin\Core\Content\Game\GameDefinition();
        $fields = $this->fields($definition);
        self::assertSame('mucki_fg_game', $definition->getEntityName());
        self::assertSame(['active' => true, 'pointsScheme' => []], $definition->getDefaults());
        self::assertTrue($fields->get('name')->is(Required::class));
        self::assertTrue($fields->get('pointsScheme')->is(Required::class));
        self::assertTrue($fields->get('sessionGames')->is(RestrictDelete::class));
        $this->assertEntityContract($definition, $fields);
        $entity = new \FamilyGamesPlugin\Core\Content\Game\GameEntity();
        self::assertTrue($entity->isActive());
        self::assertSame([], $entity->getPointsScheme());
    }

    public function testSessionAndParticipantMapping(): void
    {
        $definition = new \FamilyGamesPlugin\Core\Content\Session\SessionDefinition();
        $fields = $this->fields($definition);
        self::assertSame('mucki_fg_session', $definition->getEntityName());
        self::assertInstanceOf(DateField::class, $fields->get('startDate'));
        self::assertTrue($fields->get('startDate')->is(Required::class));
        foreach (['players', 'sessionGames'] as $name) {
            self::assertTrue($fields->get($name)->is(\Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\CascadeDelete::class));
        }
        $this->assertEntityContract($definition, $fields);
        $mapping = new \FamilyGamesPlugin\Core\Content\Session\Aggregate\SessionPlayerDefinition();
        self::assertInstanceOf(\Shopware\Core\Framework\DataAbstractionLayer\MappingEntityDefinition::class, $mapping);
        self::assertSame('mucki_fg_session_player', $mapping->getEntityName());
        $mappingFields = $this->fields($mapping);
        foreach (['sessionId', 'playerId'] as $name) {
            self::assertTrue($mappingFields->get($name)->is(PrimaryKey::class));
            self::assertTrue($mappingFields->get($name)->is(Required::class));
        }
    }

    public function testSessionGame(): void
    {
        $definition = new \FamilyGamesPlugin\Core\Content\SessionGame\SessionGameDefinition();
        $fields = $this->fields($definition);
        self::assertSame('mucki_fg_session_game', $definition->getEntityName());
        self::assertSame(['status' => 'planned'], $definition->getDefaults());
        foreach (['sessionId', 'gameId', 'status', 'position'] as $name) {
            self::assertTrue($fields->get($name)->is(Required::class));
        }
        self::assertTrue($fields->get('results')->is(\Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\CascadeDelete::class));
        $this->assertEntityContract($definition, $fields);
        self::assertSame('planned', (new \FamilyGamesPlugin\Core\Content\SessionGame\SessionGameEntity())->getStatus());
    }

    public function testResult(): void
    {
        $definition = new \FamilyGamesPlugin\Core\Content\Result\ResultDefinition();
        $fields = $this->fields($definition);
        self::assertSame('mucki_fg_result', $definition->getEntityName());
        foreach (['sessionGameId', 'playerId', 'place', 'points'] as $name) {
            self::assertTrue($fields->get($name)->is(Required::class));
        }
        $this->assertEntityContract($definition, $fields);
    }

    public function testMediaReverseAssociation(): void
    {
        $extension = new \FamilyGamesPlugin\Core\Content\Player\PlayerMediaExtension();
        $fields = new FieldCollection();
        $extension->extendFields($fields);
        $field = $fields->first();
        self::assertSame('media', $extension->getEntityName());
        self::assertSame('familyGamesPlayers', $field->getPropertyName());
        self::assertTrue($field->is(\Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\SetNullOnDelete::class));
    }

    protected function fields(EntityDefinition $definition): FieldCollection
    {
        $fields = (new \ReflectionMethod($definition, 'defineFields'))->invoke($definition);
        self::assertInstanceOf(FieldCollection::class, $fields);

        $indexed = new FieldCollection();
        foreach ($fields as $field) {
            $indexed->set($field->getPropertyName(), $field);
        }

        return $indexed;
    }

    protected function assertEntityContract(EntityDefinition $definition, FieldCollection $fields): void
    {
        $entityClass = $definition->getEntityClass();
        $collectionClass = $definition->getCollectionClass();
        $entity = new $entityClass();
        $entity->setUniqueIdentifier('0123456789abcdef0123456789abcdef');
        $collection = new $collectionClass([$entity]);
        self::assertSame($entity, $collection->first());
        foreach ($fields as $field) {
            self::assertFalse($field->is(WriteProtected::class), $field->getPropertyName());
            self::assertTrue($field->is(ApiAware::class), $field->getPropertyName());
            $name = ucfirst($field->getPropertyName());
            self::assertTrue(method_exists($entity, 'get' . $name) || method_exists($entity, 'is' . $name), $name);
            self::assertTrue(method_exists($entity, 'set' . $name), $name);
        }
    }
}
