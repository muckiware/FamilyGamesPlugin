<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Setup;

use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\CustomField\Aggregate\CustomFieldSet\CustomFieldSetEntity;
use Shopware\Core\System\CustomField\CustomFieldEntity;
use Symfony\Component\DependencyInjection\ContainerInterface;

class CustomFieldInstaller
{
    private EntityRepository $customFieldSetRepository;
    private EntityRepository $customFieldRepository;
    private string $configPath;

    public function __construct(ContainerInterface $container)
    {
        $setRepo = $container->get('custom_field_set.repository');
        assert($setRepo instanceof EntityRepository);
        $this->customFieldSetRepository = $setRepo;

        $fieldRepo = $container->get('custom_field.repository');
        assert($fieldRepo instanceof EntityRepository);
        $this->customFieldRepository = $fieldRepo;

        $this->configPath = __DIR__ . '/../CustomFields/CustomFieldSets/*.json';
    }

    public function sync(Context $context): void
    {
        foreach ($this->loadDefinitions() as $definition) {
            $name = (string) $definition['name'];
            $set = $this->findSet($name, $context);
            if ($set === null) {
                $this->createSet($definition, $context);
                $set = $this->findSet($name, $context);
            }

            if ($set === null) {
                continue;
            }

            /** @var array<int, array<string, mixed>> $customFields */
            $customFields = (array) $definition['customFields'];

            foreach ($customFields as $fieldDef) {
                if ($this->findField((string) $fieldDef['name'], $set->getId(), $context) === null) {
                    $this->createField($fieldDef, $set->getId(), $context);
                }
            }
        }
    }

    public function remove(Context $context): void
    {
        foreach ($this->loadDefinitions() as $definition) {
            $set = $this->findSet((string) $definition['name'], $context);
            if ($set === null) {
                continue;
            }

            /** @var array<int, array<string, mixed>> $customFields */
            $customFields = (array) $definition['customFields'];

            foreach ($customFields as $fieldDef) {
                $field = $this->findField((string) $fieldDef['name'], $set->getId(), $context);
                if ($field !== null) {
                    $this->customFieldRepository->delete([['id' => $field->getId()]], $context);
                }
            }

            $this->customFieldSetRepository->delete([['id' => $set->getId()]], $context);
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function loadDefinitions(): array
    {
        $definitions = [];

        foreach (glob($this->configPath) ?: [] as $file) {
            $content = file_get_contents($file);
            if ($content === false) {
                continue;
            }

            $decoded = json_decode($content, true);
            if (!is_array($decoded) || json_last_error() !== JSON_ERROR_NONE) {
                continue;
            }
            $definitions[] = $decoded;
        }

        return $definitions;
    }

    private function findSet(string $name, Context $context): ?CustomFieldSetEntity
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('name', $name));
        $criteria->setLimit(1);

        $result = $this->customFieldSetRepository->search($criteria, $context)->first();

        return $result instanceof CustomFieldSetEntity ? $result : null;
    }

    private function findField(string $name, string $setId, Context $context): ?CustomFieldEntity
    {
        $criteria = new Criteria();
        $criteria->addFilter(
            new EqualsFilter('name', $name),
            new EqualsFilter('customFieldSetId', $setId),
        );
        $criteria->setLimit(1);

        $result = $this->customFieldRepository->search($criteria, $context)->first();

        return $result instanceof CustomFieldEntity ? $result : null;
    }

    /** @param array<string, mixed> $definition */
    private function createSet(array $definition, Context $context): void
    {
        $this->customFieldSetRepository->create([[
            'id' => Uuid::randomHex(),
            'name' => $definition['name'],
            'config' => $definition['config'],
            'relations' => $definition['relations'],
        ]], $context);
    }

    /** @param array<string, mixed> $fieldDef */
    private function createField(array $fieldDef, string $setId, Context $context): void
    {
        $this->customFieldRepository->create([[
            'id' => Uuid::randomHex(),
            'name' => $fieldDef['name'],
            'type' => $fieldDef['type'],
            'config' => $fieldDef['config'],
            'customFieldSetId' => $setId,
        ]], $context);
    }
}
