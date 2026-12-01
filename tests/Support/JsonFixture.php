<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Tests\Support;

class JsonFixture
{
    public static function withEmptyField(string $json, string $key): string
    {
        return self::withFieldEqualTo($json, $key, '');
    }

    public static function withoutField(string $json, string $key): string
    {
        $data = self::load($json);
        if (array_is_list($data)) {
            /** @var list<array<mixed>> $data */
            foreach ($data as $index => $item) {
                if (!array_key_exists($key, $item)) {
                    throw new \InvalidArgumentException(sprintf('Key %s does not exist.', $key));
                }
                unset($data[$index][$key]);
            }
        } else {
            if (!array_key_exists($key, $data)) {
                throw new \InvalidArgumentException(sprintf('Key %s does not exist.', $key));
            }
            unset($data[$key]);
        }

        try {
            return json_encode($data, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \LogicException('Unable to encode JSON data.');
        }
    }

    public static function withFieldEqualTo(string $json, string $key, mixed $replacement): string
    {
        $data = self::load($json);
        if (array_is_list($data)) {
            /** @var list<array<mixed>> $data */
            foreach ($data as $index => $item) {
                if (!array_key_exists($key, $item)) {
                    throw new \InvalidArgumentException(sprintf('Key %s does not exist.', $key));
                }
                $data[$index][$key] = $replacement;
            }
        } else {
            if (!array_key_exists($key, $data)) {
                throw new \InvalidArgumentException(sprintf('Key %s does not exist.', $key));
            }
            $data[$key] = $replacement;
        }

        try {
            return json_encode($data, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \LogicException('Unable to encode JSON data.');
        }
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
}
