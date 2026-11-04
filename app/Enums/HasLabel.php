<?php

namespace App\Enums;

/** An enum case with a human-readable name for the admin. */
interface HasLabel
{
    public function label(): string;
}
