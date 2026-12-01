<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Tests\Support;

/**
 * Helper for creating variations of JSON fixtures.
 */
final class JsonFixture
{
    /**
     * Return JSON with matching field emptied.
     */
    public static function withEmptyField(string $json, int|string ...$keys): string
    {
        return self::withFieldEqualTo($json, '', ...$keys);
    }

    /**
     * Return JSON with matching field removed.
     */
    public static function withoutField(string $json, int|string ...$keys): string
    {
        $data = self::load($json);
        $data = self::change($data, $keys, remove: true);

        return self::unload($data);
    }

    /**
     * Return JSON with value replaced on matching field.
     */
    public static function withFieldEqualTo(string $json, mixed $replacement, int|string ...$keys): string
    {
        $data = self::load($json);
        $data = self::change($data, $keys, $replacement);

        return self::unload($data);
    }

    /**
     * Load provided JSON string into array.
     *
     * @return array<mixed>
     */
    public static function load(string $json): array
    {
        try {
            $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \InvalidArgumentException('Failed to decode JSON into array.');
        }

        if (!is_array($data)) {
            throw new \InvalidArgumentException('Failed to decode JSON into array.');
        }

        return $data;
    }

    /**
     * Remove whitespace from JSON string.
     */
    public static function compact(string $json): string
    {
        return self::unload(self::load($json));
    }

    /**
     * Encode provided data into JSON string.
     *
     * @param array<mixed> $data
     */
    private static function unload(array $data): string
    {
        try {
            return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (\JsonException) {
            throw new \LogicException('Unable to encode JSON data.');
        }
    }

    /**
     * Return data with end of provided path replaced or removed.
     *
     * @param array<mixed> $data
     * @param array<int|string> $keys
     *
     * @return array<mixed>
     */
    private static function change(array $data, array $keys, mixed $replacement = null, bool $remove = false): array
    {
        $key = array_shift($keys)
            ?? throw new \InvalidArgumentException('At least one key is required.');

        if (!array_key_exists($key, $data)) {
            throw new \InvalidArgumentException(sprintf('Key %s does not exist.', $key));
        }

        // Arrived at last key.
        if ($keys === []) {
            if ($remove) {
                unset($data[$key]);
            } else {
                $data[$key] = $replacement;
            }

            return $data;
        }

        // Go deeper.
        if (!is_array($data[$key])) {
            throw new \InvalidArgumentException(sprintf('Key %s is not an array.', $key));
        }
        $data[$key] = self::change($data[$key], $keys, $replacement, $remove);

        return $data;
    }
}
