<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Tests\Logging;

use GuzzleHttp\MessageFormatter;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use iswilson\CanadaPost\Logging\RedactingMessageFormatter;
use iswilson\CanadaPost\Tests\Support\FixtureFile;
use iswilson\CanadaPost\Tests\Support\JsonFixture;
use iswilson\CanadaPost\Tests\Support\XmlFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(RedactingMessageFormatter::class)]
#[Group('Logging')]
final class RedactingMessageFormatterTest extends TestCase
{
    // region Tests for ::format()
    // region Headers
    #[DataProvider('getSensitiveHttpRequestHeaders')]
    public function testRequestHeadersAreRedacted(string $redactedHeader): void
    {
        $request = new Request('POST', 'https://localhost', [
            $redactedHeader => 'testing123',
        ]);

        $messageFormatter = new RedactingMessageFormatter(new MessageFormatter(MessageFormatter::DEBUG));
        $message = $messageFormatter->format($request);

        self::assertStringContainsStringIgnoringCase(sprintf('%s: [REDACTED]', $redactedHeader), $message);
        self::assertStringNotContainsString('testing123', $message);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function getSensitiveHttpRequestHeaders(): iterable
    {
        yield 'Authorization' => ['Authorization'];
        yield 'Cookie' => ['Cookie'];
        yield 'Proxy-Authorization' => ['Proxy-Authorization'];
        yield 'Authorization in lowercase' => ['authorization'];
        yield 'Authorization in uppercase' => ['AUTHORIZATION'];
    }

    #[DataProvider('getSensitiveHttpResponseHeaders')]
    public function testResponseHeadersAreRedacted(string $redactedHeader): void
    {
        $request = new Request('POST', 'https://localhost');
        $response = new Response(200, [
            $redactedHeader => 'testing123',
        ]);

        $messageFormatter = new RedactingMessageFormatter(new MessageFormatter(MessageFormatter::DEBUG));
        $message = $messageFormatter->format($request, $response);

        self::assertStringContainsStringIgnoringCase(sprintf('%s: [REDACTED]', $redactedHeader), $message);
        self::assertStringNotContainsString('testing123', $message);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function getSensitiveHttpResponseHeaders(): iterable
    {
        yield 'Set-Cookie' => ['Set-Cookie'];
    }
    // endregion

    // region XML elements
    #[DataProvider('getSensitiveXmlFields')]
    public function testXmlFieldsAreRedacted(
        string $requestBody,
        string $responseBody,
        string $fieldName,
        string $fieldValue,
    ): void {
        $message = $this->format($requestBody, $responseBody);

        self::assertStringContainsString(sprintf('<%s>[REDACTED]</%s>', $fieldName, $fieldName), $message);
        self::assertStringNotContainsString($fieldValue, $message);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function getSensitiveXmlFields(): iterable
    {
        // Rating.
        yield 'Postal code' => [
            '<destination><domestic><postal-code>H0H0H0</postal-code></domestic></destination>',
            '',
            'postal-code',
            'H0H0H0',
        ];
        yield 'Zip code 5' => [
            '<destination><united-states><zip-code>12345</zip-code></united-states></destination>',
            '',
            'zip-code',
            '12345',
        ];
        yield 'Zip code 5-4' => [
            '<destination><united-states><zip-code>98765-4321</zip-code></united-states></destination>',
            '',
            'zip-code',
            '98765-4321',
        ];
        yield 'International postal code' => [
            XmlFixture::compact(<<<'EOF'
                <destination>
                    <international>
                        <country-code>AQ</country-code>
                        <postal-code>A1B2-C3D4</postal-code>
                    </international>
                </destination>
            EOF),
            '',
            'postal-code',
            'A1B2-C3D4',
        ];

        // Tracking.
        $trackingResponse = XmlFixture::compact(FixtureFile::load('DevProgram/get-tracking-summary.xml'));
        yield 'Destination postal ID' => ['', $trackingResponse, 'destination-postal-id', 'K1A'];
        yield 'Customer reference #1' => ['', $trackingResponse, 'customer-ref-1', 'testing123'];
        yield 'Customer reference #2' => ['', $trackingResponse, 'customer-ref-2', 'testing456'];
        yield 'Signatory name' => ['', $trackingResponse, 'signatory-name', 'testing789'];
    }

    public function testOtherXmlFieldsAreNotRedacted(): void
    {
        $message = $this->format(XmlFixture::compact(<<<'EOF'
            <mailing-scenario>
                <customer-number>9081726354</customer-number>
                <contract-id>9483726150</contract-id>
                <origin-postal-code>K1A0B1</origin-postal-code>
                <destination>
                    <international>
                        <country-code>AQ</country-code>
                    </international>
                </destination>
            </mailing-scenario>
        EOF));

        self::assertStringContainsString('<customer-number>9081726354</customer-number>', $message);
        self::assertStringContainsString('<contract-id>9483726150</contract-id>', $message);
        self::assertStringContainsString('<origin-postal-code>K1A0B1</origin-postal-code>', $message);
        self::assertStringContainsString('<country-code>AQ</country-code>', $message);
    }
    // endregion

    // region JSON fields
    #[DataProvider('getSensitiveJsonFields')]
    public function testJsonFieldsAreRedacted(
        string $requestBody,
        string $responseBody,
        string $fieldName,
        string $fieldValue,
    ): void {
        $message = $this->format($requestBody, $responseBody);

        self::assertStringContainsString(sprintf('"%s":"[REDACTED]"', $fieldName), $message);
        self::assertStringNotContainsString($fieldValue, $message);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function getSensitiveJsonFields(): iterable
    {
        // Rating.
        yield 'Postal code' => ['{"destination":{"domestic":{"postalCode":"H0H0H0"}}}', '', 'postalCode', 'H0H0H0'];
        yield 'Zip code 5' => ['{"destination":{"unitedStates":{"zipCode":"12345"}}}', '', 'zipCode', '12345'];
        yield 'Zip code 5-4' => [
            '{"destination":{"unitedStates":{"zipCode":"98765-4321"}}}',
            '',
            'zipCode',
            '98765-4321',
        ];
        yield 'International postal code' => [
            '{"destination":{"international":{"countryCode":"AQ","postalCode":"A1B2-C3D4"}}}',
            '',
            'postalCode',
            'A1B2-C3D4',
        ];

        // Tracking.
        $trackingResponse = JsonFixture::compact(FixtureFile::load('DevPortal/tracking-v1-pins.json'));
        yield 'Destination postal ID' => ['', $trackingResponse, 'destinationPostalId', 'K1A'];
        yield 'Customer reference #1' => ['', $trackingResponse, 'customerRef1', 'testing123'];
        yield 'Customer reference #2' => ['', $trackingResponse, 'customerRef2', 'testing456'];
    }

    public function testJsonFieldWithEscapedQuoteIsFullyRedacted(): void
    {
        $message = $this->format(responseBody: '{"customerRef1":"before\"after","eventType":"INDUCTION"}');

        self::assertStringContainsString('"customerRef1":"[REDACTED]"', $message);
        self::assertStringNotContainsString('after', $message);
        self::assertStringContainsString('"eventType":"INDUCTION"', $message);
    }

    public function testOtherJsonFieldsAreNotRedacted(): void
    {
        $message = $this->format(JsonFixture::compact(<<<'JSON'
            {
                "customerNumber": "9081726354",
                "contractId": "9483726150",
                "originPostalCode": "K1A0B1",
                "countryCode": "AQ"
            }
        JSON));

        self::assertStringContainsString('"customerNumber":"9081726354"', $message);
        self::assertStringContainsString('"contractId":"9483726150"', $message);
        self::assertStringContainsString('"originPostalCode":"K1A0B1"', $message);
        self::assertStringContainsString('"countryCode":"AQ"', $message);
    }
    // endregion
    // endregion

    /**
     * Format request/response with redacting message formatter using defaults.
     */
    private function format(string $requestBody = '', string $responseBody = ''): string
    {
        $formatter = new RedactingMessageFormatter(new MessageFormatter(MessageFormatter::DEBUG));

        return $formatter->format(
            new Request('POST', 'https://localhost', body: $requestBody),
            new Response(body: $responseBody),
        );
    }
}
