<?php

declare(strict_types=1);

namespace FriendsOfTYPO3\Interest\OpenApi;

use FriendsOfTYPO3\Interest\Utility\TcaUtility;
use TYPO3\CMS\Core\DataHandling\TableColumnType;
use TYPO3\CMS\Core\Schema\Field\FieldTypeInterface;

/**
 * Describes the values that can be sent for a field as a JSON Schema.
 */
class FieldSchemaFactory
{
    /**
     * @param string $table
     * @param FieldTypeInterface $field
     * @return array<string, mixed>|null Null if it doesn't make sense to send a value for the field.
     */
    public function create(string $table, FieldTypeInterface $field): ?array
    {
        if (TcaUtility::isRelationalField($table, $field->getName())) {
            return $this->createRelation($field);
        }

        return match (TableColumnType::tryFrom($field->getType())) {
            null,
            // The language is a part of the remote ID.
            TableColumnType::LANGUAGE,
            TableColumnType::NONE,
            TableColumnType::PASSTHROUGH,
            TableColumnType::USER => null,
            TableColumnType::CHECK => ['type' => ['integer', 'boolean']],
            TableColumnType::DATETIME => [
                'type' => ['string', 'integer'],
                'description' => 'ISO 8601 date and time, or a Unix timestamp.',
            ],
            TableColumnType::FLEX, TableColumnType::JSON => ['type' => ['object', 'array', 'string']],
            TableColumnType::NUMBER => $this->createNumber($field),
            TableColumnType::PASSWORD => ['type' => 'string', 'format' => 'password'],
            TableColumnType::RADIO, TableColumnType::SELECT => $this->createSelect($field),
            default => $this->createString($field),
        };
    }

    /**
     * @param FieldTypeInterface $field
     * @return array<string, mixed>
     */
    private function createRelation(FieldTypeInterface $field): array
    {
        $configuration = $field->getConfiguration();

        $tables = match (TableColumnType::tryFrom($field->getType())) {
            TableColumnType::CATEGORY => 'sys_category',
            TableColumnType::FILE => 'sys_file_reference',
            TableColumnType::GROUP => $configuration['allowed'] ?? '',
            default => $configuration['foreign_table'] ?? '',
        };

        $description = match ($tables) {
            '' => 'Remote IDs of records.',
            '*' => 'Remote IDs of records in any table.',
            default => 'Remote IDs of records in ' . str_replace(',', ', ', str_replace(' ', '', $tables)) . '.',
        };

        return ['$ref' => '#/components/schemas/Relation', 'description' => $description];
    }

    /**
     * @param FieldTypeInterface $field
     * @return array<string, mixed>
     */
    private function createNumber(FieldTypeInterface $field): array
    {
        $configuration = $field->getConfiguration();

        return array_filter(
            [
                'type' => ($configuration['format'] ?? '') === 'decimal' ? 'number' : 'integer',
                'minimum' => $configuration['range']['lower'] ?? null,
                'maximum' => $configuration['range']['upper'] ?? null,
            ],
            is_scalar(...)
        );
    }

    /**
     * @param FieldTypeInterface $field
     * @return array<string, mixed>
     */
    private function createSelect(FieldTypeInterface $field): array
    {
        $configuration = $field->getConfiguration();

        $schema = ['type' => ['string', 'integer']];

        $values = array_filter(
            array_column($configuration['items'] ?? [], 'value'),
            static fn(mixed $value): bool => $value !== '--div--'
        );

        // Not an enumeration, as more items can be added by TSconfig or a function.
        return $values === [] ? $schema : $schema + ['examples' => array_values($values)];
    }

    /**
     * @param FieldTypeInterface $field
     * @return array<string, mixed>
     */
    private function createString(FieldTypeInterface $field): array
    {
        $maxLength = (int)($field->getConfiguration()['max'] ?? 0);

        return $maxLength > 0 ? ['type' => 'string', 'maxLength' => $maxLength] : ['type' => 'string'];
    }
}
