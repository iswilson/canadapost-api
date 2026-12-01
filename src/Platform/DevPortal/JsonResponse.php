<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Platform\DevPortal;

use iswilson\CanadaPost\Exception\CanadaPostException;
use Psr\Http\Message\ResponseInterface;

/**
 * Process responses from the Canada Post Developer Portal (JSON) platform.
 *
 * @internal
 */
final class JsonResponse
{
    /**
     * @return array<string, mixed>
     */
    public static function toItem(ResponseInterface $response, string $expectedKey): array
    {
        $data = self::toArray($response);

        // Response must not be a list and must contain the expected key.
        if (array_is_list($data) || !array_key_exists($expectedKey, $data)) {
            throw new CanadaPostException(
                sprintf(
                    'Canada Post API returned valid JSON but required structure is missing,'
                    . ' expected an object containing %s.',
                    $expectedKey,
                ),
                httpStatusCode: $response->getStatusCode(),
            );
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function toItems(ResponseInterface $response, string $expectedKey): array
    {
        $data = self::toArray($response);

        // Response must be a list and each item must contain expected key.
        if (!array_is_list($data) || count(array_column($data, $expectedKey)) !== count($data)) {
            throw new CanadaPostException(
                sprintf(
                    'Canada Post API returned valid JSON but required structure is missing,'
                    . ' expected a list of objects each containing %s.',
                    $expectedKey,
                ),
                httpStatusCode: $response->getStatusCode(),
            );
        }

        /** @var list<array<string, mixed>> $data */
        return $data;
    }

    /**
     * Decode JSON response into an array and check for error messages.
     *
     * @return array<mixed>
     *
     * @throws CanadaPostException
     *   On empty response / invalid JSON / error messages found.
     */
    private static function toArray(ResponseInterface $response): array
    {
        $responseBody = (string) $response->getBody();
        if ($responseBody === '') {
            throw new CanadaPostException(
                'Canada Post API returned an empty response.',
                httpStatusCode: $response->getStatusCode(),
            );
        }

        try {
            $data = json_decode($responseBody, true, flags: \JSON_THROW_ON_ERROR | \JSON_BIGINT_AS_STRING);
        } catch (\JsonException) {
            throw new CanadaPostException(
                'Canada Post API returned invalid JSON.',
                httpStatusCode: $response->getStatusCode(),
            );
        }

        if (!is_array($data)) {
            throw new CanadaPostException(
                'Canada Post API returned invalid JSON.',
                httpStatusCode: $response->getStatusCode(),
            );
        }

        $errorMessages = self::parseErrorMessages($data);
        // No errors + OK status code.
        if ($errorMessages === [] && $response->getStatusCode() === 200) {
            return $data;
        }

        $errorCodes = (count($errorMessages) > 0) ? array_column($errorMessages, 'code') : ['no error code'];
        throw new CanadaPostException(
            sprintf('Canada Post API request failed (%s).', implode(', ', $errorCodes)),
            errors: $errorMessages,
            httpStatusCode: $response->getStatusCode(),
        );
    }

    /**
     * Parse a JSON response into an array of error codes + messages.
     *
     * @param array<mixed> $data
     *
     * @return list<array{code: string, message: string}>
     */
    public static function parseErrorMessages(array $data): array
    {
        $messages = [];

        // Validation format:
        // {
        //     "title": "Validation failed",
        //     "detail": "Errors occurred while processing the request.",
        //     "errors": [
        //         {
        //             "errorCode": "TEST1",
        //             "message": "Test error number 1."
        //         }
        //     ]
        // }
        $errors = $data['errors'] ?? [];
        if (!is_array($errors)) {
            $errors = [];
        }
        foreach ($errors as $error) {
            if (!is_array($error)) {
                continue;
            }
            $messages[] = [
                'code' => self::extractText($error, 'errorCode') ?? '',
                'message' => self::extractText($error, 'message') ?? '',
            ];
        }

        // Gateway format:
        // {
        //     "httpCode": "401",
        //     "httpMessage": "TEST",
        //     "moreInformation": "Test error."
        // }
        if (
            $messages === []
            && array_key_exists('moreInformation', $data)
        ) {
            $messages[] = [
                'code' => self::extractText($data, 'httpCode') ?? '',
                'message' => sprintf(
                    '%s: %s',
                    self::extractText($data, 'httpMessage') ?? 'No message',
                    self::extractText($data, 'moreInformation') ?? 'No details.',
                ),
            ];
        }

        // OAuth format:
        // {
        //     "error": "test",
        //     "error_description": "Test error."
        // }
        if (
            $messages === []
            && array_key_exists('error', $data)
        ) {
            $messages[] = [
                'code' => self::extractText($data, 'error') ?? '',
                'message' => self::extractText($data, 'error_description') ?? '',
            ];
        }

        return $messages;
    }

    /**
     * @param array<mixed> $data
     *
     * @return string|null
     *   Returns null if value is empty or missing.
     *
     * @throws CanadaPostException
     *   When value isn't text.
     */
    public static function extractText(array $data, string ...$keys): ?string
    {
        $text = self::extractValue($data, $keys) ?? '';

        if (!is_string($text) && !is_int($text)) {
            throw new CanadaPostException('Canada Post API returned an invalid text value.');
        }

        $text = trim((string) $text);
        return $text === '' ? null : $text;
    }

    /**
     * @param array<mixed> $data
     *
     * @return int|null
     *   Returns null if value is empty or missing.
     *
     * @throws CanadaPostException
     *   On invalid number.
     */
    public static function extractInt(array $data, string ...$keys): ?int
    {
        $text = self::extractText($data, ...$keys);
        if ($text === null) {
            return null;
        }

        if (!ctype_digit($text)) {
            throw new CanadaPostException('Canada Post API returned an invalid number.');
        }

        return (int) $text;
    }

    /**
     * @param array<mixed> $data
     *
     * @return float|int|null
     *   Returns null if value is missing.
     *
     * @throws CanadaPostException
     *   On invalid number.
     */
    public static function extractNumber(array $data, string ...$keys): float|int|null
    {
        $number = self::extractValue($data, $keys);

        if ($number !== null && !is_float($number) && !is_int($number)) {
            throw new CanadaPostException('Canada Post API returned an invalid number.');
        }

        return $number;
    }

    /**
     * @param array<mixed> $data
     *
     * @return \DateTimeImmutable|null
     *   Returns null if value is empty or missing.
     *
     * @throws CanadaPostException
     *   On invalid or malformed date.
     */
    public static function extractDateTime(array $data, string $key, string $format = '!Y-m-d'): ?\DateTimeImmutable
    {
        $text = self::extractText($data, $key);
        if ($text === null) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat($format, $text, new \DateTimeZone('UTC'));
        if ($date === false) {
            throw new CanadaPostException('Canada Post API returned a malformed date.');
        }

        // Formatted date (minus ! field reset char) should match text.
        if ($date->format(ltrim($format, '!')) !== $text) {
            throw new CanadaPostException('Canada Post API returned an invalid date.');
        }

        return $date;
    }

    /**
     * Convert ISO datetime string to DateTimeImmutable, truncated to seconds.
     *
     * @param array<mixed> $data
     *
     * @return \DateTimeImmutable|null
     *   Returns null if value is empty or missing.
     *
     * @throws CanadaPostException
     *   On invalid or malformed date.
     */
    public static function extractIsoDateTime(array $data, string ...$keys): ?\DateTimeImmutable
    {
        $text = self::extractText($data, ...$keys);
        if ($text === null) {
            return null;
        }

        // Cut anything smaller than a second.
        $text = preg_replace('/(T\d{2}:\d{2}:\d{2})([\d.]?)+/', '$1', $text)
            ?? throw new CanadaPostException('Canada Post API returned a malformed date.');

        $date = \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, $text);
        if ($date === false) {
            throw new CanadaPostException('Canada Post API returned a malformed date.');
        }

        // Formatted date should match text (convert Z to timezone offset).
        if ($date->format(\DateTimeInterface::ATOM) !== str_replace('Z', '+00:00', $text)) {
            throw new CanadaPostException('Canada Post API returned an invalid date.');
        }

        return $date;
    }

    /**
     * Walk provided path and return value at end (or null if missing).
     *
     * @param array<mixed> $data
     * @param array<int|string> $keys
     *   List of array keys to walk through.
     *
     * @throws CanadaPostException
     *   When part of the path (except end) isn't an array.
     */
    private static function extractValue(array $data, array $keys): mixed
    {
        $key = array_shift($keys)
            ?? throw new \LogicException('At least one key is required.');

        if (!array_key_exists($key, $data)) {
            return null;
        }

        // Arrived at last key.
        if ($keys === []) {
            return $data[$key];
        }

        // Check if next step is null.
        if ($data[$key] === null) {
            return null;
        }

        // Check if we can go deeper.
        if (!is_array($data[$key])) {
            throw new CanadaPostException(sprintf('Canada Post API returned an invalid value for %s.', $key));
        }

        // Go deeper.
        return self::extractValue($data[$key], $keys);
    }
}
