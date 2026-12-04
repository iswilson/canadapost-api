<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Tests\Platform\DevPortal;

use GuzzleHttp\Psr7\Response;
use iswilson\CanadaPost\Exception\CanadaPostException;
use iswilson\CanadaPost\Exception\InvalidArgumentException;
use iswilson\CanadaPost\Platform\DevPortal\RatingClient;
use iswilson\CanadaPost\Platform\Transport;
use iswilson\CanadaPost\Rating\Destination;
use iswilson\CanadaPost\Rating\Parcel;
use iswilson\CanadaPost\Rating\PriceQuote;
use iswilson\CanadaPost\Rating\ShipmentOption;
use iswilson\CanadaPost\Tests\Support\FixtureFile;
use iswilson\CanadaPost\Tests\Support\JsonFixture;
use iswilson\CanadaPost\Tests\Support\TestValues;
use iswilson\CanadaPost\Tests\Support\Traits\HttpMockHandlerTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

#[CoversClass(RatingClient::class)]
#[Group('DevPortal')]
#[Group('Rating')]
final class RatingClientTest extends TestCase
{
    use HttpMockHandlerTrait;

    // region Tests for ::getRates()
    public function testRequest(): void
    {
        $request = $this->getRatesTransaction(contractId: TestValues::CONTRACT_ID)['request'];

        self::assertSame('POST', $request->getMethod());
        self::assertStringEndsWith('/rating/v1/prices', $request->getUri()->getPath());
        self::assertSame('en-CA', $request->getHeaderLine('Accept-Language'));
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame('application/json', $request->getHeaderLine('Accept'));

        self::assertStringContainsString(
            '"contractId":"' . TestValues::CONTRACT_ID . '"',
            (string) $request->getBody(),
        );
    }
    // endregion

    // region Tests for ::buildRequestJson() via ::getRates()
    public function testServiceCodesAreNormalizedAndDeduplicated(): void
    {
        $requestBody = (string) $this->getRatesTransaction(serviceCodes: [
            'dom.ep',
            'DOM.eP',
            'DOM.XP',
            '  dom.xp   ',
        ])['request']->getBody();

        self::assertStringContainsString('"services":["DOM.EP","DOM.XP"]', $requestBody);
    }

    public function testInvalidServiceCode(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported service code');
        $this->getRatesTransaction(serviceCodes: ['invalid']);
    }

    public function testOptionCodesAreNormalizedAndDeduplicated(): void
    {
        $requestBody = (string) $this->getRatesTransaction(shipmentOptions: [
            new ShipmentOption('  so   '),
            new ShipmentOption('PA21'),
            new ShipmentOption('SO'),
        ])['request']->getBody();

        self::assertStringContainsString('"options":[{"optionCode":"SO"},{"optionCode":"PA21"}]', $requestBody);
    }

    public function testOptionCodesIncludeAmount(): void
    {
        $requestBody = (string) $this->getRatesTransaction(
            shipmentOptions: [new ShipmentOption('COD', 100)],
        )['request']->getBody();

        self::assertStringContainsString('"options":[{"optionCode":"COD","optionAmount":1}]', $requestBody);
    }

    #[DataProvider('getParcelCharacteristics')]
    public function testSendsParcelCharacteristics(
        int $weightGrams,
        ?int $lengthMm,
        ?int $widthMm,
        ?int $heightMm,
        string $expectedJson,
    ): void {
        $requestBody = (string) $this->getRatesTransaction(
            parcel: new Parcel($weightGrams, $lengthMm, $widthMm, $heightMm),
        )['request']->getBody();

        self::assertStringContainsString($expectedJson, $requestBody);
    }

    /**
     * @return iterable<string, array{int, int|null, int|null, int|null, string}>
     */
    public static function getParcelCharacteristics(): iterable
    {
        yield 'Weight only' => [
            500,
            null, null, null,
            '"parcelCharacteristics":{"weight":0.5}',
        ];
        yield 'Include unsorted dimensions' => [
            500,
            654, 321, 9999,
            '"parcelCharacteristics":{"weight":0.5,"dimensions":{"length":999.9,"width":65.4,"height":32.1}}',
        ];
    }

    #[DataProvider('getDestinations')]
    public function testSendsToDestination(Destination $destination, string $expectedJson): void
    {
        $requestBody = (string) $this->getRatesTransaction(
            destination: $destination,
        )['request']->getBody();

        self::assertStringContainsString($expectedJson, $requestBody);
    }

    /**
     * @return iterable<string, array{Destination, string}>
     */
    public static function getDestinations(): iterable
    {
        yield 'Canada' => [
            new Destination('CA', 'H0H0H0'),
            '"destination":{"domestic":{"postalCode":"H0H0H0"}}',
        ];
        yield 'US' => [
            new Destination('US', '12345'),
            '"destination":{"unitedStates":{"zipCode":"12345"}}',
        ];
        yield 'International with postal code' => [
            new Destination('AQ', 'A1B2C3D4'),
            '"destination":{"international":{"countryCode":"AQ","postalCode":"A1B2C3D4"}}',
        ];
        yield 'International without postal code' => [
            new Destination('AQ'),
            '"destination":{"international":{"countryCode":"AQ"}}',
        ];
    }

    public function testOriginPostalCodeIsNormalized(): void
    {
        $requestBody = (string) $this->getRatesTransaction(
            originPostalCode: ' h0h-0h0 ',
        )['request']->getBody();

        self::assertStringContainsString('"originPostalCode":"H0H0H0"', $requestBody);
    }

    public function testSendsExpectedMailingDate(): void
    {
        $requestBody = (string) $this->getRatesTransaction(
            expectedMailingDate: new \DateTimeImmutable('2026-12-01', new \DateTimeZone('UTC')),
        )['request']->getBody();

        self::assertStringContainsString('"expectedMailingDate":"2026-12-01"', $requestBody);
    }

    public function testOmitExpectedMailingDateIfNotProvided(): void
    {
        $requestBody = (string) $this->getRatesTransaction()['request']->getBody();

        self::assertStringNotContainsString('"expectedMailingDate"', $requestBody);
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
        $result = $this->getRatesTransaction('[]')['result'];

        self::assertSame([], $result);
    }

    public function testResponseWithErrorMessages(): void
    {
        try {
            $this->getRatesTransaction(FixtureFile::load('DevPortal/error-validation.json'));
            self::fail('Expected CanadaPostException exception to be thrown.');
        } catch (CanadaPostException $e) {
            self::assertCount(3, $e->errors);
            self::assertTrue($e->hasErrorCode('TEST3'));
            self::assertTrue($e->hasErrorCode('TEST2'));
            self::assertTrue($e->hasErrorCode('TEST1'));
            self::assertStringContainsString('TEST3, TEST2, TEST1', $e->getMessage());
        }
    }

    #[DataProvider('getMissingOrEmptyRequiredFields')]
    public function testResponseWithMissingOrEmptyRequiredFields(string $json, string $expectedExceptionMessage): void
    {
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage($expectedExceptionMessage);
        $this->getRatesTransaction($json);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function getMissingOrEmptyRequiredFields(): iterable
    {
        $json = FixtureFile::load('DevPortal/rating-v1-prices.json');
        yield 'Missing service code' => [
            JsonFixture::withoutField($json, 0, 'serviceCode'),
            'list of objects each containing serviceCode',
        ];
        yield 'Empty service code' => [JsonFixture::withEmptyField($json, 0, 'serviceCode'), 'service code'];
        yield 'Missing service name' => [JsonFixture::withoutField($json, 0, 'serviceName'), 'service name'];
        yield 'Empty service name' => [JsonFixture::withEmptyField($json, 0, 'serviceName'), 'service name'];
        yield 'Missing total due' => [JsonFixture::withoutField($json, 0, 'priceDetails', 'due'), 'total due amount'];
        yield 'Empty total due' => [JsonFixture::withEmptyField($json, 0, 'priceDetails', 'due'), 'invalid number'];
        yield 'Empty tax' => [
            JsonFixture::withEmptyField($json, 0, 'priceDetails', 'taxes', 'pst', 'amt'),
            'invalid number',
        ];
    }

    #[DataProvider('getMissingOrEmptyOptionalFields')]
    public function testResponseMissingOrEmptyOptionalFields(
        string $json,
        string $propertyName,
        mixed $expectedValue,
    ): void {
        $result = $this->getRatesTransaction($json)['result'];

        // @phpstan-ignore property.dynamicName
        self::assertSame($expectedValue, $result[0]->$propertyName);
    }

    /**
     * @return iterable<string, array{string, string, mixed}>
     */
    public static function getMissingOrEmptyOptionalFields(): iterable
    {
        $json = FixtureFile::load('DevPortal/rating-v1-prices.json');
        yield 'Missing HST amount' => [
            JsonFixture::withoutField($json, 0, 'priceDetails', 'taxes', 'hst', 'amt'),
            'hstCents',
            0,
        ];
        yield 'Missing PST' => [
            JsonFixture::withoutField($json, 0, 'priceDetails', 'taxes', 'pst'),
            'pstCents',
            0,
        ];
        yield 'Missing all taxes' => [
            JsonFixture::withoutField($json, 0, 'priceDetails', 'taxes'),
            'gstCents',
            0,
        ];
        yield 'Null taxes' => [
            JsonFixture::withFieldEqualTo($json, null, 0, 'priceDetails', 'taxes'),
            'gstCents',
            0,
        ];
        yield 'Missing expected transit time' => [
            JsonFixture::withoutField($json, 0, 'serviceStandard', 'expectedTransitTime'),
            'expectedTransitTimeDays',
            null,
        ];
        yield 'Empty expected transit time' => [
            JsonFixture::withEmptyField($json, 0, 'serviceStandard', 'expectedTransitTime'),
            'expectedTransitTimeDays',
            null,
        ];
        yield 'Missing expected delivery date' => [
            JsonFixture::withoutField($json, 0, 'serviceStandard', 'expectedDeliveryDate'),
            'expectedDeliveryDate',
            null,
        ];
        yield 'Empty expected delivery date' => [
            JsonFixture::withEmptyField($json, 0, 'serviceStandard', 'expectedDeliveryDate'),
            'expectedDeliveryDate',
            null,
        ];
    }
    // endregion

    // region Tests for ::formatDecimal()
    #[DataProvider('getValidFormatDecimalInputs')]
    public function testFormatDecimal(int $value, int $decimalPlaces, float $expectedValue): void
    {
        self::assertSame($expectedValue, RatingClient::formatDecimal($value, $decimalPlaces));
    }

    /**
     * @return iterable<string, array{int, int, float}>
     */
    public static function getValidFormatDecimalInputs(): iterable
    {
        yield 'Zero' => [0, 3, 0];
        yield 'Needs padding' => [1, 3, 0.001];
        yield 'Minimum decimal places' => [123, 1, 12.3];
        yield 'Digits equal to decimal places' => [123, 3, 0.123];
        yield 'More digits than decimal places' => [1234, 3, 1.234];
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
    public function testValidFormatDollarToCentsAmounts(float|int $value, int $expectedValue): void
    {
        self::assertSame($expectedValue, RatingClient::convertDollarsToCents($value));
    }

    /**
     * @return iterable<string, array{float|int, int}>
     */
    public static function getValidFormatDollarToCentsAmounts(): iterable
    {
        yield 'Two decimals' => [12.34, 1234];
        yield 'One decimal' => [12.3, 1230];
        yield 'No decimals' => [12, 1200];
        yield 'Zero with two decimals' => [0.00, 0];
        yield 'Zero with one decimal' => [0.0, 0];
        yield 'Zero with no decimals' => [0, 0];
        yield 'Maximum amount' => [99999.99, 9999999];
        // Common float troublemakers.
        yield '0.29' => [0.29, 29];
        yield '0.57' => [0.57, 57];
        yield '0.58' => [0.58, 58];
        yield '1.14' => [1.14, 114];
        yield '4.35' => [4.35, 435];
        yield '19.99' => [19.99, 1999];
    }

    #[DataProvider('getInvalidFormatDollarToCentsAmounts')]
    public function testInvalidFormatDollarToCentsAmounts(float|int $value): void
    {
        $this->expectException(CanadaPostException::class);
        RatingClient::convertDollarsToCents($value);
    }

    /**
     * @return iterable<string, array{float|int}>
     */
    public static function getInvalidFormatDollarToCentsAmounts(): iterable
    {
        yield 'Negative' => [-12.34];
        yield 'Too many decimal places (1)' => [1.005];
        yield 'Too many decimal places (2)' => [12.345];
    }
    // endregion

    /**
     * Build DevPortal rating client with defaults.
     */
    private function rating(callable $handler, ?string $contractId = null): RatingClient
    {
        return new RatingClient(
            new Transport('https://localhost', ['handler' => $handler]),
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
        ?string $json = null,
        int $statusCode = 200,
        ?string $contractId = null,
        string $originPostalCode = 'H0H0H0',
        Destination $destination = new Destination('CA', 'H0H0H0'),
        Parcel $parcel = new Parcel(500),
        array $shipmentOptions = [],
        array $serviceCodes = [],
        ?\DateTimeImmutable $expectedMailingDate = null,
    ): array {
        if ($json === null) {
            $json = FixtureFile::load('DevPortal/rating-v1-prices.json');
        }

        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response($statusCode, [], $json),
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
