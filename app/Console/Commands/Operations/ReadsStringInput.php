<?php

declare(strict_types=1);

namespace App\Console\Commands\Operations;

/**
 * Typed access to scalar console input. Laravel types argument() and option()
 * as array|string|float|int|bool|null; for a scalar argument or a value option
 * the console only ever yields a string or null, which is narrowed here.
 * Anything else (an omitted option, a flag, an array option) reads as ''.
 */
trait ReadsStringInput
{
    private function stringArgument(string $key): string
    {
        $value = $this->argument($key);

        return is_string($value) ? $value : '';
    }

    private function stringOption(string $key): string
    {
        $value = $this->option($key);

        return is_string($value) ? $value : '';
    }
}
