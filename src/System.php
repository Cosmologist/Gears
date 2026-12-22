<?php

namespace Cosmologist\Gears;

/**
 * Utilities for accessing the system and runtime environment.
 */
class System
{
    /** Return the environment variable's value or $default if it is unset. */
    public static function getEnv(string $key, mixed $default = null): mixed
    {
        return (false === $value = getenv($key)) ? $default : $value;
    }

    public static function hasOption(string|null $nameLong, string|null $nameShort = null): bool
    {
        foreach ([$nameLong, $nameShort] as $name) {
            $name = trim($name, "- \t\n\r\0\x0B");

            foreach ($_SERVER['argv'] as $argIndex => $arg) {
                if ($argIndex === 0) {
                    continue;
                }

                if (preg_match('/(?:^|\s)-{1,2}[a-zA-Z0-9_-]+(?=\s|=|$)/s', $name)) {
                    return true;
                }
            }
        }

        return false;
    }
}