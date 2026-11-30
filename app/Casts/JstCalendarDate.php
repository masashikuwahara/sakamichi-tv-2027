<?php

declare(strict_types=1);

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/** A civil JST date, not a UTC instant. No timezone conversion. */
final class JstCalendarDate implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $this->validate($key, $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $this->validate($key, $value);
    }

    private function validate(string $key, mixed $value): ?string
    {
        if ($value === null) {
            return null; // The DB enforces NOT NULL where required.
        }
        if (!is_string($value) || !preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $value, $parts)
            || (int) $parts[1] < 1000
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new InvalidArgumentException($key.' must be a valid YYYY-MM-DD calendar date (1000–9999).');
        }
        return $value;
    }
}
