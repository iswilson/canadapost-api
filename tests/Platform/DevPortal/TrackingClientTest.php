<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Tests\Platform\DevPortal;

use GuzzleHttp\Psr7\Response;
use iswilson\CanadaPost\Exception\CanadaPostException;
use iswilson\CanadaPost\Exception\InvalidArgumentException;
use iswilson\CanadaPost\Exception\NotFoundException;
use iswilson\CanadaPost\Platform\DevPortal\TrackingClient;
use iswilson\CanadaPost\Platform\Transport;
use iswilson\CanadaPost\Tests\Support\FixtureFile;
use iswilson\CanadaPost\Tests\Support\JsonFixture;
use iswilson\CanadaPost\Tests\Support\Traits\HttpMockHandlerTrait;
use iswilson\CanadaPost\Tracking\DeliveryOptionCompleted;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

#[CoversClass(TrackingClient::class)]
#[Group('DevPortal')]
#[Group('Tracking')]
final class TrackingClientTest extends TestCase
{
    use HttpMockHandlerTrait;

    #[DataProvider('getValidPins')]
    public function testSummaryRequestWithValidPins(string $pin, string $expectedValue): void
    {
        $request = $this->getTrackingSummaryRequest($pin);
        self::assertSame(sprintf('/tracking/v1/pins/%s/summaries', $expectedValue), $request->getUri()->getPath());
        self::assertSame('GET', $request->getMethod());
        self::assertSame('application/json', $request->getHeaderLine('Accept'));
        self::assertSame('en-CA', $request->getHeaderLine('Accept-Language'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function getValidPins(): iterable
    {
        yield '12 characters' => ['AB1234567890', 'AB1234567890'];
        yield '13 characters' => ['ABC1234567890', 'ABC1234567890'];
        yield '16 characters' => ['1234567890123456', '1234567890123456'];
        yield 'Lowercase' => ['abcdef1234567890', 'ABCDEF1234567890'];
        yield 'Has padding' => ['  1234567890123456   ', '1234567890123456'];
    }

    #[DataProvider('getInvalidPins')]
    public function testSummaryRequestWithInvalidPins(string $pin): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid PIN');
        $this->getTrackingSummaryRequest($pin);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function getInvalidPins(): iterable
    {
        yield '11 characters' => ['A1234567890'];
        yield '14 characters' => ['ABCD1234567890'];
        yield '15 characters' => ['ABCDE1234567890'];
        yield '17 characters' => ['ABCDEFG1234567890'];
        yield 'Empty' => [''];
        yield 'Symbols' => ['@B123$567890'];
        yield 'Separated with spaces' => ['AB12 3456 7890'];
        yield 'Path traversal' => ['../../../test'];
    }

    public function testFullSummary(): void
    {
        $json = FixtureFile::load('DevPortal/tracking-v1-pins.json');

        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(200, [], $json),
        ]);

        $pinSummary = $this->tracking($handlerStack)->getSummary('1234567890123456');
        self::assertSame('1234567890123456', $pinSummary->pin);
        self::assertSame('H0H', $pinSummary->originPostalId);
        self::assertSame('K1A', $pinSummary->destinationPostalId);
        self::assertSame('ON', $pinSummary->destinationProvince);
        self::assertSame('Xpresspost', $pinSummary->serviceName);
        self::assertSame('2026-12-22T00:00:00+00:00', $pinSummary->mailedOnDate?->format(\DateTimeInterface::ATOM));
        self::assertSame(
            '2026-12-23T00:00:00+00:00',
            $pinSummary->expectedDeliveryDate?->format(\DateTimeInterface::ATOM),
        );
        self::assertSame(
            '2026-12-25T00:00:00+00:00',
            $pinSummary->actualDeliveryDate?->format(\DateTimeInterface::ATOM),
        );
        self::assertSame(DeliveryOptionCompleted::Satisfied, $pinSummary->deliveryOptionCompletedInd);
        self::assertSame('20261225:070000', $pinSummary->eventDateTime?->format('Ymd:His'));
        self::assertSame('Item successfully delivered', $pinSummary->eventDescription);
        self::assertSame('2026-12-24T00:00:00+00:00', $pinSummary->attemptedDate?->format(\DateTimeInterface::ATOM));
        self::assertSame('DELIVERED', $pinSummary->eventType);
        self::assertSame('OTTAWA,ON', $pinSummary->eventLocation);
    }

    public function testEmptySummaryFields(): void
    {
        $json = <<<'JSON'
            [
                {
                    "pin": 1234567890123456,
                    "originPostalId": "",
                    "destinationPostalId": "",
                    "destinationProvince": "",
                    "serviceName": "",
                    "mailedOnDate": "",
                    "expectedDeliveryDate": "",
                    "actualDeliveryDate": "",
                    "deliveryOptionCompletedInd": "",
                    "eventDateTime": "",
                    "eventDescription": "",
                    "attemptedDate": "",
                    "customerRef1": "",
                    "customerRef2": "",
                    "returnPin": "",
                    "eventType": "",
                    "eventLocation": ""
                }
            ]
        JSON;

        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(200, [], $json),
        ]);

        $pinSummary = $this->tracking($handlerStack)->getSummary('1234567890123456');
        self::assertSame('1234567890123456', $pinSummary->pin);
        self::assertNull($pinSummary->originPostalId);
        self::assertNull($pinSummary->destinationPostalId);
        self::assertNull($pinSummary->destinationProvince);
        self::assertNull($pinSummary->serviceName);
        self::assertNull($pinSummary->mailedOnDate);
        self::assertNull($pinSummary->expectedDeliveryDate);
        self::assertNull($pinSummary->actualDeliveryDate);
        self::assertNull($pinSummary->deliveryOptionCompletedInd);
        self::assertNull($pinSummary->eventDateTime);
        self::assertNull($pinSummary->eventDescription);
        self::assertNull($pinSummary->attemptedDate);
        self::assertNull($pinSummary->eventType);
        self::assertNull($pinSummary->eventLocation);
    }

    public function testEmptySummary(): void
    {
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(200, [], '[]'),
        ]);

        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('empty tracking summary');
        $this->tracking($handlerStack)->getSummary('1234567890123456');
    }

    public function testMissingPin(): void
    {
        $json = FixtureFile::load('DevPortal/tracking-v1-pins.json');

        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(200, [], JsonFixture::withoutField($json, 0, 'pin')),
        ]);

        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('required structure is missing, expected a list of objects each containing pin');
        $this->tracking($handlerStack)->getSummary('1234567890123456');
    }

    public function testEmptyPin(): void
    {
        $json = FixtureFile::load('DevPortal/tracking-v1-pins.json');

        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(200, [], JsonFixture::withEmptyField($json, 0, 'pin')),
        ]);

        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('empty PIN');
        $this->tracking($handlerStack)->getSummary('1234567890123456');
    }

    public function testPinSummaryErrorField(): void
    {
        $json = <<<'JSON'
            [
                {
                    "pin": 1234567890123456,
                    "error": {
                      "code": "TEST",
                      "descEn": "Test error.",
                      "descFr": "Erreur de test."
                    }
                }
            ]
        JSON;

        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(200, [], $json),
        ]);

        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('error for the PIN');
        $this->tracking($handlerStack)->getSummary('1234567890123456');
    }

    public function testPinNotFoundError(): void
    {
        $json = <<<'JSON'
            {
                "title": "Validation failed",
                "detail": "Errors occurred while processing the request.",
                "errors": [
                    {
                        "errorCode": "004",
                        "message": "No Pin History."
                    }
                ]
            }
        JSON;

        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(404, [], $json),
        ]);

        try {
            $this->tracking($handlerStack)->getSummary('1234567890123456');
            self::fail('Expected NotFoundException exception to be thrown.');
        } catch (NotFoundException $e) {
            self::assertStringContainsString('no tracking history', $e->getMessage());
            self::assertTrue($e->hasErrorCode('004'));
            self::assertSame(404, $e->httpStatusCode);
            self::assertInstanceOf(CanadaPostException::class, $e->getPrevious());
        }
    }

    public function testOtherErrors(): void
    {
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(400, [], FixtureFile::load('DevPortal/error-validation.json')),
        ]);

        try {
            $this->tracking($handlerStack)->getSummary('1234567890123456');
            self::fail('Expected CanadaPostException exception to be thrown.');
        } catch (CanadaPostException $e) {
            self::assertStringContainsString('request failed', $e->getMessage());
            self::assertNotInstanceOf(NotFoundException::class, $e);
        }
    }

    public function testInvalidDeliveryOptionCompletedValue(): void
    {
        $json = FixtureFile::load('DevPortal/tracking-v1-pins.json');

        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(200, [], JsonFixture::withFieldEqualTo($json, '3', 0, 'deliveryOptionCompletedInd')),
        ]);

        $pinSummary = $this->tracking($handlerStack)->getSummary('1234567890123456');
        self::assertNull($pinSummary->deliveryOptionCompletedInd);
    }

    private function tracking(callable $handler): TrackingClient
    {
        return new TrackingClient(
            new Transport('https://localhost', ['handler' => $handler]),
        );
    }

    private function getTrackingSummaryRequest(string $pin): RequestInterface
    {
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(200, [], FixtureFile::load('DevPortal/tracking-v1-pins.json')),
        ]);

        $this->tracking($handlerStack)->getSummary($pin);

        return $historyContainer[0]['request'];
    }
}
