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

    public static function hasOption(string $name, array $args): bool
    {
        return array_key_exists($name, $args);
    }
}