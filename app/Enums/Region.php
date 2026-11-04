<?php

namespace App\Enums;

/** Metropolitan Adelaide regions used to group service areas. */
enum Region: string
{
    case North = 'north';
    case East = 'east';
    case South = 'south';
    case West = 'west';
    case Central = 'central';

    public function label(): string
    {
        return match ($this) {
            self::North => 'Northern suburbs',
            self::East => 'Eastern suburbs',
            self::South => 'Southern suburbs',
            self::West => 'Western suburbs',
            self::Central => 'City & inner suburbs',
        };
    }
}
