<?php declare(strict_types=1);
/**
 * @category   Shopware Plugin
 * @package    FamilyGamesPlugin
 * @copyright  Copyright (c) 2026 by Muckiware
 * @license    MIT
 * @author     Muckiware
 */
namespace FamilyGamesPlugin\Scoring;

class PointsScheme
{
    /** @param list<array{place: int, points: int}> $rows */
    protected function __construct(protected readonly array $rows) {}

    /** @param array<mixed> $rows */
    public static function fromArray(array $rows): PointsScheme
    {
        if (!array_is_list($rows)) {
            throw new InvalidPointsSchemeException('The points scheme must be an ordered list.');
        }

        $validatedRows = [];
        foreach ($rows as $index => $row) {
            if (!is_array($row)
                || ($row['place'] ?? null) !== $index + 1
                || !is_int($row['points'] ?? null)
                || $row['points'] < 0
            ) {
                throw new InvalidPointsSchemeException(
                    'Places must be consecutive integers starting at 1 and points must be non-negative integers.',
                );
            }
            $validatedRows[] = ['place' => $index + 1, 'points' => $row['points']];
        }

        return new self($validatedRows);
    }

    public function pointsForPlace(int $place): int
    {
        return $this->rows[$place - 1]['points'] ?? 0;
    }

    /** @return list<array{place: int, points: int}> */
    public function toArray(): array
    {
        return $this->rows;
    }
}
