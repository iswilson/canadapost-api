<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Tests\Platform\DevProgram;

use GuzzleHttp\Psr7\Response;
use iswilson\CanadaPost\Exception\CanadaPostException;
use iswilson\CanadaPost\Platform\DevProgram\ServiceInfoClient;
use iswilson\CanadaPost\Platform\Transport;
use iswilson\CanadaPost\ServiceInfo\InfoMessage;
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

#[CoversClass(ServiceInfoClient::class)]
#[CoversClass(InfoMessage::class)]
#[Group('DevProgram')]
#[Group('ServiceInfo')]
final class ServiceInfoClientTest extends TestCase
{
    use HttpMockHandlerTrait;

    // region Tests for ::getServiceInfo()
    public function testRequest(): void
    {
        $request = $this->getServiceInfoTransaction()['request'];

        self::assertSame('GET', $request->getMethod());
        self::assertSame('/rs/serviceinfo/shipment', $request->getUri()->getPath());
        self::assertSame('messageType=SO', $request->getUri()->getQuery());
        self::assertSame('application/vnd.cpc.serviceinfo-v2+xml', $request->getHeaderLine('Accept'));
        self::assertSame('en-CA', $request->getHeaderLine('Accept-Language'));
    }
    // endregion

    // region Tests for ::parseInfoMessages() via ::getServiceInfo()
    public function testSuccessfulResponse(): void
    {
        $result = $this->getServiceInfoTransaction()['result'];

        self::assertSame('Message 1.', $result[0]->messageText);
        self::assertSame('2026-01-01T21:00:00-05:00', $result[0]->fromDateTime->format(\DateTimeInterface::ATOM));
        self::assertSame('2026-01-02T04:00:00-05:00', $result[0]->toDateTime->format(\DateTimeInterface::ATOM));
    }

    public function testSuccessfulResponseWithNoMessages(): void
    {
        $result = $this->getServiceInfoTransaction('<info-messages></info-messages>')['result'];

        self::assertSame([], $result);
    }

    public function testSuccessfulResponseWithMultipleMessages(): void
    {
        $xml = FixtureFile::load('DevProgram/get-service-info-multiple.xml');
        $result = $this->getServiceInfoTransaction($xml)['result'];

        self::assertCount(2, $result);
        self::assertSame('Message 1.', $result[0]->messageText);
        self::assertSame('Message 2.', $result[1]->messageText);
    }

    #[DataProvider('getMissingOrEmptyFields')]
    public function testMissingOrEmptyFields(string $xml, string $expectedExceptionMessage): void
    {
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage($expectedExceptionMessage);
        $this->getServiceInfoTransaction($xml)['result'];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function getMissingOrEmptyFields(): iterable
    {
        $xml = FixtureFile::load('DevProgram/get-service-info.xml');
        yield 'Empty message text' => [XmlFixture::withEmptyElement($xml, 'message-text'), 'empty info message'];
        yield 'Empty start date' => [XmlFixture::withEmptyElement($xml, 'from-datetime'), 'empty start date and time'];
        yield 'Empty end date' => [XmlFixture::withEmptyElement($xml, 'to-datetime'), 'empty end date and time'];
        yield 'Missing message text' => [XmlFixture::withoutElement($xml, 'message-text'), 'empty info message'];
        yield 'Missing start date' => [XmlFixture::withoutElement($xml, 'from-datetime'), 'empty start date and time'];
        yield 'Missing end date' => [XmlFixture::withoutElement($xml, 'to-datetime'), 'empty end date and time'];
    }

    public function testFailedResponse(): void
    {
        try {
            $this->getServiceInfoTransaction(FixtureFile::load('DevProgram/error-multiple.xml'), 400)['result'];
            self::fail('Expected CanadaPostException exception to be thrown.');
        } catch (CanadaPostException $e) {
            self::assertSame(400, $e->httpStatusCode);
            self::assertCount(2, $e->errors);
            self::assertTrue($e->hasErrorCode('TEST2'));
            self::assertTrue($e->hasErrorCode('TEST1'));
        }
    }
    // endregion

    /**
     * Build DevProgram ServiceInfo client with defaults.
     */
    private function serviceInfo(callable $handler): ServiceInfoClient
    {
        return new ServiceInfoClient(
            new Transport(
                'https://localhost',
                ['handler' => $handler, 'auth' => [TestValues::USERNAME, TestValues::PASSWORD]],
            ),
        );
    }

    /**
     * Run getServiceInfo() with defaults and return full transaction + result.
     *
     * @return array{
     *     request: RequestInterface,
     *     response: ResponseInterface|null,
     *     error: mixed,
     *     options: array<string, mixed>,
     *     result: list<InfoMessage>,
     * }
     */
    private function getServiceInfoTransaction(?string $xml = null, int $statusCode = 200): array
    {
        if ($xml === null) {
            $xml = FixtureFile::load('DevProgram/get-service-info.xml');
        }

        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response($statusCode, body: $xml),
        ]);

        // Add key 'result' for response after it passed through send.
        $result = $this->serviceInfo($handlerStack)->getServiceInfo();
        $firstTransaction = $historyContainer[0] ?? throw new \LogicException('No request sent.');
        $firstTransaction['result'] = $result;

        return $firstTransaction;
    }
}
