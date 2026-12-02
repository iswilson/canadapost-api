<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Tests\Logging;

use GuzzleHttp\MessageFormatter;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use iswilson\CanadaPost\CanadaPost;
use iswilson\CanadaPost\Logging\LogType;
use iswilson\CanadaPost\Logging\RedactingMessageFormatter;
use iswilson\CanadaPost\Rating\Destination;
use iswilson\CanadaPost\Rating\Parcel;
use iswilson\CanadaPost\Tests\Support\Doubles\SpyLogger;
use iswilson\CanadaPost\Tests\Support\FixtureFile;
use iswilson\CanadaPost\Tests\Support\JsonFixture;
use iswilson\CanadaPost\Tests\Support\TestValues;
use iswilson\CanadaPost\Tests\Support\Traits\HttpMockHandlerTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(RedactingMessageFormatter::class)]
#[Group('Logging')]
final class RedactingMessageFormatterTest extends TestCase
{
    use HttpMockHandlerTrait;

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

    #[DataProvider('getSensitiveXmlRatingFields')]
    public function testXmlRatingRequestFieldsAreRedactedFromLog(
        string $fieldName,
        string $countryCode,
        string $postalCode,
    ): void {
        $spyLogger = new SpyLogger();
        $this->getSentXmlRatingRequest($spyLogger, new Destination($countryCode, $postalCode));
        self::assertStringContainsString(
            sprintf('<%s>[REDACTED]</%s>', $fieldName, $fieldName),
            $spyLogger->sole(LogType::Request)->message,
        );
        self::assertStringNotContainsString($postalCode, $spyLogger->sole(LogType::Request)->message);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function getSensitiveXmlRatingFields(): iterable
    {
        yield 'Postal code' => ['postal-code', 'CA', 'H0H0H0'];
        yield 'Zip code 5' => ['zip-code', 'US', '98765'];
        yield 'Zip code 5-4' => ['zip-code', 'US', '98765-4321'];
        yield 'International postal code' => ['postal-code', 'AQ', 'A1B2-C3D4'];
    }

    #[DataProvider('getSensitiveJsonRatingFields')]
    public function testJsonRatingRequestFieldsAreRedactedFromLog(
        string $fieldName,
        string $countryCode,
        string $postalCode,
    ): void {
        $spyLogger = new SpyLogger();
        $this->getSentJsonRatingRequest($spyLogger, new Destination($countryCode, $postalCode));
        self::assertStringContainsString(
            sprintf('"%s":"[REDACTED]"', $fieldName),
            $spyLogger->sole(LogType::Request)->message,
        );
        self::assertStringNotContainsString($postalCode, $spyLogger->sole(LogType::Request)->message);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function getSensitiveJsonRatingFields(): iterable
    {
        yield 'Postal code' => ['postalCode', 'CA', 'H0H0H0'];
        yield 'Zip code 5' => ['zipCode', 'US', '98765'];
        yield 'Zip code 5-4' => ['zipCode', 'US', '98765-4321'];
        yield 'International postal code' => ['postalCode', 'AQ', 'A1B2-C3D4'];
    }

    #[DataProvider('getSensitiveXmlTrackingFields')]
    public function testXmlTrackingResponseFieldsAreRedactedFromLog(string $fieldName, string $fieldValue): void
    {
        $spyLogger = new SpyLogger();
        $this->getSentXmlTrackingRequest($spyLogger);
        self::assertStringContainsString(
            sprintf('<%s>[REDACTED]</%s>', $fieldName, $fieldName),
            $spyLogger->sole(LogType::Response)->message,
        );
        self::assertStringNotContainsString($fieldValue, $spyLogger->sole(LogType::Response)->message);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function getSensitiveXmlTrackingFields(): iterable
    {
        yield 'Destination postal ID' => ['destination-postal-id', 'K1A'];
        yield 'Customer reference #1' => ['customer-ref-1', 'testing123'];
        yield 'Customer reference #2' => ['customer-ref-2', 'testing456'];
        yield 'Signatory name' => ['signatory-name', 'testing789'];
    }

    #[DataProvider('getSensitiveJsonTrackingFields')]
    public function testJsonTrackingResponseFieldsAreRedactedFromLog(string $fieldName, string $fieldValue): void
    {
        $spyLogger = new SpyLogger();
        $this->getSentJsonTrackingRequest($spyLogger);
        self::assertStringContainsString(
            sprintf('"%s":"[REDACTED]"', $fieldName),
            $spyLogger->sole(LogType::Response)->message,
        );
        self::assertStringNotContainsString($fieldValue, $spyLogger->sole(LogType::Response)->message);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function getSensitiveJsonTrackingFields(): iterable
    {
        yield 'Destination postal ID' => ['destinationPostalId', 'K1A'];
        yield 'Customer reference #1' => ['customerRef1', 'testing123'];
        yield 'Customer reference #2' => ['customerRef2', 'testing456'];
    }

    public function testOtherXmlRequestFieldsAreNotRedacted(): void
    {
        $spyLogger = new SpyLogger();
        $this->getSentXmlRatingRequest($spyLogger, new Destination('AQ'));
        self::assertStringContainsString(
            '<customer-number>' . TestValues::CUSTOMER_NUMBER . '</customer-number>',
            $spyLogger->sole(LogType::Request)->message,
        );
        self::assertStringContainsString(
            '<contract-id>' . TestValues::CONTRACT_ID . '</contract-id>',
            $spyLogger->sole(LogType::Request)->message,
        );
        self::assertStringContainsString(
            '<origin-postal-code>K1A0B1</origin-postal-code>',
            $spyLogger->sole(LogType::Request)->message,
        );
        self::assertStringContainsString(
            '<country-code>AQ</country-code>',
            $spyLogger->sole(LogType::Request)->message,
        );
    }

    public function testOtherJsonRequestFieldsAreNotRedacted(): void
    {
        $spyLogger = new SpyLogger();
        $this->getSentJsonRatingRequest($spyLogger, new Destination('AQ'));
        self::assertStringContainsString(
            '"customerNumber":"' . TestValues::CUSTOMER_NUMBER . '"',
            $spyLogger->sole(LogType::Request)->message,
        );
        self::assertStringContainsString(
            '"contractId":"' . TestValues::CONTRACT_ID . '"',
            $spyLogger->sole(LogType::Request)->message,
        );
        self::assertStringContainsString(
            '"originPostalCode":"K1A0B1"',
            $spyLogger->sole(LogType::Request)->message,
        );
        self::assertStringContainsString(
            '"countryCode":"AQ"',
            $spyLogger->sole(LogType::Request)->message,
        );
    }

    private function getSentXmlRatingRequest(
        LoggerInterface $logger,
        ?Destination $destination = null,
    ): RequestInterface {
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(body: FixtureFile::load('DevProgram/get-rates.xml')),
        ]);

        CanadaPost::devProgram(
            TestValues::USERNAME,
            TestValues::PASSWORD,
            TestValues::CUSTOMER_NUMBER,
            TestValues::CONTRACT_ID,
            logger: $logger,
            handler: $handlerStack,
        )
            ->rating()
            ->getRates(
                'K1A0B1',
                $destination ?? new Destination('CA', 'H0H0H0'),
                new Parcel(500),
            );

        return $historyContainer[0]['request'];
    }

    private function getSentJsonRatingRequest(
        LoggerInterface $logger,
        ?Destination $destination = null,
    ): RequestInterface {
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(body: JsonFixture::compact(FixtureFile::load('DevPortal/rating-v1-prices.json'))),
        ]);

        CanadaPost::devPortal(
            TestValues::ACCESS_TOKEN,
            TestValues::CUSTOMER_NUMBER,
            TestValues::CONTRACT_ID,
            logger: $logger,
            handler: $handlerStack,
        )
            ->rating()
            ->getRates(
                'K1A0B1',
                $destination ?? new Destination('CA', 'H0H0H0'),
                new Parcel(500),
            );

        return $historyContainer[0]['request'];
    }

    private function getSentXmlTrackingRequest(LoggerInterface $logger): RequestInterface
    {
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(body: FixtureFile::load('DevProgram/get-tracking-summary.xml')),
        ]);

        CanadaPost::devProgram(
            TestValues::USERNAME,
            TestValues::PASSWORD,
            TestValues::CUSTOMER_NUMBER,
            TestValues::CONTRACT_ID,
            logger: $logger,
            handler: $handlerStack,
        )
            ->tracking()
            ->getSummary('ABCDEF1234567890');

        return $historyContainer[0]['request'];
    }

    private function getSentJsonTrackingRequest(LoggerInterface $logger): RequestInterface
    {
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(body: JsonFixture::compact(FixtureFile::load('DevPortal/tracking-v1-pins.json'))),
        ]);

        CanadaPost::devPortal(
            TestValues::ACCESS_TOKEN,
            TestValues::CUSTOMER_NUMBER,
            TestValues::CONTRACT_ID,
            logger: $logger,
            handler: $handlerStack,
        )->tracking()->getSummary('ABCDEF1234567890');

        return $historyContainer[0]['request'];
    }
}
