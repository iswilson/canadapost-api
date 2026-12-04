<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Logging;

use GuzzleHttp\MessageFormatterInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Redacts content from log messages.
 *
 * The following is replaced with [REDACTED]:
 *   - HTTP request headers: authorization, cookie, proxy-authorization.
 *   - HTTP response headers: set-cookie.
 *   - HTTP request/response body XML/JSON fields with customer PII:
 *       - Rating: postal code, zip code.
 *       - Tracking: destination postal ID, customer reference fields, signatory
 *         name (XML only).
 *
 * @internal
 */
final readonly class RedactingMessageFormatter implements MessageFormatterInterface
{
    private const string REDACTED_MESSAGE = '[REDACTED]';

    private const array REDACTED_HEADERS = [
        // Request.
        'Authorization',
        'Cookie',
        'Proxy-Authorization',
        // Response.
        'Set-Cookie',
    ];

    private const array REDACTED_XML_ELEMENTS = [
        // Rating.
        'postal-code',
        'zip-code',
        // Tracking.
        'destination-postal-id',
        'customer-ref-1',
        'customer-ref-2',
        'signatory-name',
    ];

    private const array REDACTED_JSON_FIELDS = [
        // Rating.
        'postalCode',
        'zipCode',
        // Tracking.
        'destinationPostalId',
        'customerRef1',
        'customerRef2',
    ];

    public function __construct(private MessageFormatterInterface $inner) {}

    public function format(
        RequestInterface $request,
        ?ResponseInterface $response = null,
        ?\Throwable $error = null,
    ): string {
        // Redact sensitive headers from request/response.
        foreach (self::REDACTED_HEADERS as $header) {
            if ($request->hasHeader($header)) {
                $request = $request->withHeader($header, self::REDACTED_MESSAGE);
            }
            if ($response !== null && $response->hasHeader($header)) {
                $response = $response->withHeader($header, self::REDACTED_MESSAGE);
            }
        }

        $message = $this->inner->format($request, $response, $error);

        // Redact sensitive XML elements.
        $elements = implode('|', self::REDACTED_XML_ELEMENTS);
        $message = (string) preg_replace(
            '#<(' . $elements . ')>[^<]*</\\1>#',
            '<$1>' . self::REDACTED_MESSAGE . '</$1>',
            $message,
        );

        // Redact sensitive JSON fields (string values, including escaped
        // quotes).
        $fields = implode('|', self::REDACTED_JSON_FIELDS);
        return (string) preg_replace(
            '#"(' . $fields . ')":"(?:[^"\\\\]|\\\\.)*"#',
            '"$1":"' . self::REDACTED_MESSAGE . '"',
            $message,
        );
    }
}
