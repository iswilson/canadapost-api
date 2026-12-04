<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Tests\Platform\DevProgram;

use GuzzleHttp\Psr7\Response;
use iswilson\CanadaPost\Exception\CanadaPostException;
use iswilson\CanadaPost\Exception\InvalidArgumentException;
use iswilson\CanadaPost\Platform\DevProgram\RatingClient;
use iswilson\CanadaPost\Platform\Transport;
use iswilson\CanadaPost\Rating\Destination;
use iswilson\CanadaPost\Rating\Parcel;
use iswilson\CanadaPost\Rating\PriceQuote;
use iswilson\CanadaPost\Rating\ShipmentOption;
use iswilson\CanadaPost\Tests\Support\FixtureFile;
use iswilson\CanadaPost\Tests\Support\TestValues;
use iswilson\CanadaPost\Tests\Support\Traits\HttpMockHandlerTrait;
use iswilson\CanadaPost\Tests\Support\XmlFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

#[CoversClass(RatingClient::class)]
#[Group('DevProgram')]
#[Group('Rating')]
final class RatingClientTest extends TestCase
{
    use HttpMockHandlerTrait;

    // region Tests for ::getRates()
    public function testRequest(): void
    {
        $request = $this->getRatesTransaction(contractId: TestValues::CONTRACT_ID)['request'];

        self::assertSame('POST', $request->getMethod());
        self::assertSame('/rs/ship/price', $request->getUri()->getPath());
        self::assertSame('application/vnd.cpc.ship.rate-v4+xml', $request->getHeaderLine('Content-Type'));
        self::assertSame('application/vnd.cpc.ship.rate-v4+xml', $request->getHeaderLine('Accept'));
        self::assertSame('en-CA', $request->getHeaderLine('Accept-Language'));

        self::assertStringContainsString(
            '<contract-id>' . TestValues::CONTRACT_ID . '</contract-id>',
            (string) $request->getBody(),
        );
    }
    // endregion

    // region Tests for ::buildRequestXml() via ::getRates()
    public function testServiceCodesAreNormalizedAndDeduplicated(): void
    {
        $doc = XmlFixture::load((string) $this->getRatesTransaction(serviceCodes: [
            'dom.ep',
            'DOM.eP',
            'DOM.XP',
            '  dom.xp   ',
        ])['request']->getBody());

        self::assertCount(2, $doc->getElementsByTagName('service-code'));
        self::assertSame('DOM.EP', $doc->getElementsByTagName('service-code')->item(0)?->textContent);
        self::assertSame('DOM.XP', $doc->getElementsByTagName('service-code')->item(1)?->textContent);
    }

    public function testInvalidServiceCode(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported service code');
        $this->getRatesTransaction(serviceCodes: ['invalid']);
    }

    public function testOptionCodesAreNormalizedAndDeduplicated(): void
    {
        $doc = XmlFixture::load((string) $this->getRatesTransaction(shipmentOptions: [
            new ShipmentOption('  so   '),
            new ShipmentOption('PA21'),
            new ShipmentOption('SO'),
        ])['request']->getBody());

        self::assertCount(2, $doc->getElementsByTagName('option-code'));
        self::assertSame('SO', $doc->getElementsByTagName('option-code')->item(0)?->textContent);
        self::assertSame('PA21', $doc->getElementsByTagName('option-code')->item(1)?->textContent);
    }

    public function testOptionCodesIncludeAmount(): void
    {
        $doc = XmlFixture::load((string) $this->getRatesTransaction(
            shipmentOptions: [new ShipmentOption('COD', 100)],
        )['request']->getBody());

        self::assertSame('COD', $doc->getElementsByTagName('option-code')->item(0)?->textContent);
        self::assertSame('1.00', $doc->getElementsByTagName('option-amount')->item(0)?->textContent);
    }

    #[DataProvider('getParcelCharacteristics')]
    public function testSendsParcelCharacteristics(
        int $weightGrams,
        ?int $lengthMm,
        ?int $widthMm,
        ?int $heightMm,
        string $expectedXml,
    ): void {
        $requestBody = (string) $this->getRatesTransaction(
            parcel: new Parcel($weightGrams, $lengthMm, $widthMm, $heightMm),
        )['request']->getBody();

        self::assertStringContainsString($expectedXml, $requestBody);
    }

    /**
     * @return iterable<string, array{int, int|null, int|null, int|null, string}>
     */
    public static function getParcelCharacteristics(): iterable
    {
        yield 'Weight only' => [
            500,
            null, null, null,
            '<parcel-characteristics><weight>0.500</weight></parcel-characteristics>',
        ];
        yield 'Include unsorted dimensions' => [
            500,
            654, 321, 9999,
            XmlFixture::compact(<<<'EOF'
                <parcel-characteristics>
                    <weight>0.500</weight>
                    <dimensions>
                        <length>999.9</length>
                        <width>65.4</width>
                        <height>32.1</height>
                    </dimensions>
                </parcel-characteristics>
            EOF),
        ];
    }

    #[DataProvider('getDestinations')]
    public function testSendsToDestination(Destination $destination, string $expectedXml): void
    {
        $requestBody = (string) $this->getRatesTransaction(
            destination: $destination,
        )['request']->getBody();

        self::assertStringContainsString($expectedXml, $requestBody);
    }

    /**
     * @return iterable<string, array{Destination, string}>
     */
    public static function getDestinations(): iterable
    {
        yield 'Canada' => [
            new Destination('CA', 'H0H0H0'),
            '<destination><domestic><postal-code>H0H0H0</postal-code></domestic></destination>',
        ];
        yield 'US' => [
            new Destination('US', '12345'),
            '<destination><united-states><zip-code>12345</zip-code></united-states></destination>',
        ];
        yield 'International with postal code' => [
            new Destination('AQ', 'A1B2C3D4'),
            XmlFixture::compact(<<<'EOF'
                <destination>
                    <international>
                        <country-code>AQ</country-code>
                        <postal-code>A1B2C3D4</postal-code>
                    </international>
                </destination>
            EOF),
        ];
        yield 'International without postal code' => [
            new Destination('AQ'),
            '<destination><international><country-code>AQ</country-code></international></destination>',
        ];
    }

    public function testOriginPostalCodeIsNormalized(): void
    {
        $requestBody = (string) $this->getRatesTransaction(
            originPostalCode: ' h0h-0h0 ',
        )['request']->getBody();

        self::assertStringContainsString('<origin-postal-code>H0H0H0</origin-postal-code>', $requestBody);
    }

    public function testSendsExpectedMailingDate(): void
    {
        $requestBody = (string) $this->getRatesTransaction(
            expectedMailingDate: new \DateTimeImmutable('2026-12-01', new \DateTimeZone('UTC')),
        )['request']->getBody();

        self::assertStringContainsString('<expected-mailing-date>2026-12-01</expected-mailing-date>', $requestBody);
    }

    public function testOmitExpectedMailingDateIfNotProvided(): void
    {
        $requestBody = (string) $this->getRatesTransaction()['request']->getBody();

        self::assertStringNotContainsString('<expected-mailing-date>', $requestBody);
    }
    // endregion

    // region Tests for ::parsePriceQuotes() via ::getRates()
    public function testValidRatingResponse(): void
    {
        $result = $this->getRatesTransaction()['result'];

        self::assertEquals([
            new PriceQuote(
                'DOM.EP',
                'Expedited Parcel',
                1130,
                hstCents: 130,
                expectedTransitTimeDays: 2,
                expectedDeliveryDate: new \DateTimeImmutable('2026-12-25', new \DateTimeZone('UTC')),
            ),
            new PriceQuote(
                'DOM.XP',
                'Xpresspost',
                2260,
                hstCents: 260,
                expectedTransitTimeDays: 1,
                expectedDeliveryDate: new \DateTimeImmutable('2026-12-24', new \DateTimeZone('UTC')),
            ),
        ], $result);
    }

    public function testEmptyPriceQuotes(): void
    {
        $result = $this->getRatesTransaction(
            '<?xml version="1.0" encoding="UTF-8"?><price-quotes></price-quotes>',
        )['result'];

        self::assertSame([], $result);
    }

    public function testResponseWithErrorMessages(): void
    {
        try {
            $this->getRatesTransaction(FixtureFile::load('DevProgram/error-multiple.xml'));
            self::fail('Expected CanadaPostException exception to be thrown.');
        } catch (CanadaPostException $e) {
            self::assertCount(2, $e->errors);
            self::assertTrue($e->hasErrorCode('TEST2'));
            self::assertTrue($e->hasErrorCode('TEST1'));
            self::assertStringContainsString('TEST2, TEST1', $e->getMessage());
        }
    }

    #[DataProvider('getMissingOrEmptyRequiredFields')]
    public function testResponseWithMissingOrEmptyRequiredFields(string $xml, string $expectedExceptionMessage): void
    {
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage($expectedExceptionMessage);
        $this->getRatesTransaction($xml);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function getMissingOrEmptyRequiredFields(): iterable
    {
        $xml = FixtureFile::load('DevProgram/get-rates.xml');
        yield 'Missing service code' => [XmlFixture::withoutElement($xml, 'service-code'), 'service code'];
        yield 'Empty service code' => [XmlFixture::withEmptyElement($xml, 'service-code'), 'service code'];
        yield 'Missing service name' => [XmlFixture::withoutElement($xml, 'service-name'), 'service name'];
        yield 'Empty service name' => [XmlFixture::withEmptyElement($xml, 'service-name'), 'service name'];
        yield 'Missing total due' => [XmlFixture::withoutElement($xml, 'due'), 'dollar amount'];
        yield 'Empty total due' => [XmlFixture::withEmptyElement($xml, 'due'), 'dollar amount'];
        yield 'Empty tax' => [XmlFixture::withEmptyElement($xml, 'pst'), 'dollar amount'];
    }

    #[DataProvider('getMissingOrEmptyOptionalFields')]
    public function testResponseMissingOrEmptyOptionalFields(
        string $xml,
        string $propertyName,
        mixed $expectedValue,
    ): void {
        $result = $this->getRatesTransaction($xml)['result'];

        // @phpstan-ignore property.dynamicName
        self::assertSame($expectedValue, $result[0]->$propertyName);
    }

    /**
     * @return iterable<string, array{string, string, mixed}>
     */
    public static function getMissingOrEmptyOptionalFields(): iterable
    {
        $xml = FixtureFile::load('DevProgram/get-rates.xml');
        yield 'Missing tax' => [XmlFixture::withoutElement($xml, 'hst'), 'hstCents', 0];
        yield 'Missing expected transit time' => [
            XmlFixture::withoutElement($xml, 'expected-transit-time'),
            'expectedTransitTimeDays',
            null,
        ];
        yield 'Empty expected transit time' => [
            XmlFixture::withEmptyElement($xml, 'expected-transit-time'),
            'expectedTransitTimeDays',
            null,
        ];
        yield 'Missing expected delivery date' => [
            XmlFixture::withoutElement($xml, 'expected-delivery-date'),
            'expectedDeliveryDate',
            null,
        ];
        yield 'Empty expected delivery date' => [
            XmlFixture::withEmptyElement($xml, 'expected-delivery-date'),
            'expectedDeliveryDate',
            null,
        ];
    }
    // endregion

    // region Tests for ::formatDecimal()
    #[DataProvider('getValidFormatDecimalInputs')]
    public function testFormatDecimal(int $value, int $decimalPlaces, string $expectedValue): void
    {
        self::assertSame($expectedValue, RatingClient::formatDecimal($value, $decimalPlaces));
    }

    /**
     * @return iterable<string, array{int, int, string}>
     */
    public static function getValidFormatDecimalInputs(): iterable
    {
        yield 'Zero' => [0, 3, '0.000'];
        yield 'Needs padding' => [1, 3, '0.001'];
        yield 'Minimum decimal places' => [123, 1, '12.3'];
        yield 'Digits equal to decimal places' => [123, 3, '0.123'];
        yield 'More digits than decimal places' => [1234, 3, '1.234'];
    }

    #[DataProvider('getInvalidFormatDecimalInputs')]
    public function testInvalidFormatDecimal(int $value, int $decimalPlaces, string $expectedExceptionMessage): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedExceptionMessage);
        RatingClient::formatDecimal($value, $decimalPlaces);
    }

    /**
     * @return iterable<string, array{int, int, string}>
     */
    public static function getInvalidFormatDecimalInputs(): iterable
    {
        yield 'Negative value' => [-1, 3, 'must not be negative'];
        yield 'Negative decimal places' => [123, -1, 'must be greater than 0'];
        yield 'Zero decimal places' => [123, 0, 'must be greater than 0'];
    }
    // endregion

    // region Tests for ::convertDollarsToCents()
    #[DataProvider('getValidFormatDollarToCentsAmounts')]
    public function testValidFormatDollarToCentsAmounts(string $value, int $expectedValue): void
    {
        self::assertSame($expectedValue, RatingClient::convertDollarsToCents($value));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function getValidFormatDollarToCentsAmounts(): iterable
    {
        yield 'Two decimals' => ['12.34', 1234];
        yield 'One decimal' => ['12.3', 1230];
        yield 'No decimals' => ['12', 1200];
        yield 'Zero with two decimals' => ['0.00', 0];
        yield 'Zero with one decimal' => ['0.0', 0];
        yield 'Zero with no decimals' => ['0', 0];
        yield 'Has padding' => [' 12.34 ', 1234];
    }

    #[DataProvider('getInvalidFormatDollarToCentsAmounts')]
    public function testInvalidFormatDollarToCentsAmounts(string $value): void
    {
        $this->expectException(CanadaPostException::class);
        RatingClient::convertDollarsToCents($value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function getInvalidFormatDollarToCentsAmounts(): iterable
    {
        yield 'Empty' => [''];
        yield 'Too many dots' => ['1.2.3'];
        yield 'Too many decimals' => ['1.234'];
        yield 'Negative' => ['-12.34'];
        yield 'Letters' => ['A1.23'];
    }
    // endregion

    /**
     * Build DevProgram rating client with defaults.
     */
    private function rating(callable $handler, ?string $contractId = null): RatingClient
    {
        return new RatingClient(
            new Transport(
                'https://localhost',
                ['handler' => $handler, 'auth' => [TestValues::USERNAME, TestValues::PASSWORD]],
            ),
            TestValues::CUSTOMER_NUMBER,
            $contractId,
        );
    }

    /**
     * Run getRates() with defaults and return full transaction with result.
     *
     * @param list<ShipmentOption> $shipmentOptions
     * @param list<string> $serviceCodes
     *
     * @return array{
     *     request: RequestInterface,
     *     response: ResponseInterface|null,
     *     error: mixed,
     *     options: array<string, mixed>,
     *     result: list<PriceQuote>,
     * }
     */
    private function getRatesTransaction(
        ?string $xml = null,
        int $statusCode = 200,
        ?string $contractId = null,
        string $originPostalCode = 'H0H0H0',
        Destination $destination = new Destination('CA', 'H0H0H0'),
        Parcel $parcel = new Parcel(500),
        array $shipmentOptions = [],
        array $serviceCodes = [],
        ?\DateTimeImmutable $expectedMailingDate = null,
    ): array {
        if ($xml === null) {
            $xml = FixtureFile::load('DevProgram/get-rates.xml');
        }

        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response($statusCode, [], $xml),
        ]);

        // Add key 'result' for response after it passed through send.
        $result = $this->rating($handlerStack, $contractId)->getRates(
            $originPostalCode,
            $destination,
            $parcel,
            $shipmentOptions,
            $serviceCodes,
            $expectedMailingDate,
        );
        $firstTransaction = $historyContainer[0] ?? throw new \LogicException('No request sent.');
        $firstTransaction['result'] = $result;

        return $firstTransaction;
    }
}
