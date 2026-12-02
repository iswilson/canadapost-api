<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Tests;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use iswilson\CanadaPost\CanadaPost;
use iswilson\CanadaPost\Logging\LogType;
use iswilson\CanadaPost\Platform\DevProgram\DevProgram;
use iswilson\CanadaPost\Rating\Destination;
use iswilson\CanadaPost\Rating\Parcel;
use iswilson\CanadaPost\Rating\PriceQuote;
use iswilson\CanadaPost\Tests\Support\Doubles\SpyLogger;
use iswilson\CanadaPost\Tests\Support\FixtureFile;
use iswilson\CanadaPost\Tests\Support\TestValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(CanadaPost::class)]
#[CoversClass(DevProgram::class)]
#[Group('Logging')]
final class LoggingTest extends TestCase
{
    public function testRatingWithLogging(): void
    {
        $spyLogger = new SpyLogger();
        $this->getRatingResponse($spyLogger);
        self::assertCount(2, $spyLogger->records());
        self::assertCount(1, $spyLogger->records(LogType::Request));
        self::assertCount(1, $spyLogger->records(LogType::Response));
    }

    public function testRatingWithoutLogging(): void
    {
        $priceQuotes = $this->getRatingResponse();
        self::assertCount(2, $priceQuotes);
    }

    public function testTrackingWithLogging(): void
    {
        $spyLogger = new SpyLogger();
        $mock = new MockHandler([
            new Response(body: FixtureFile::load('DevProgram/get-tracking-summary.xml')),
        ]);
        $handlerStack = HandlerStack::create($mock);

        CanadaPost::devProgram(
            TestValues::USERNAME,
            TestValues::PASSWORD,
            TestValues::CUSTOMER_NUMBER,
            logger: $spyLogger,
            handler: $handlerStack,
        )->tracking()->getSummary(
            'ABCDEF1234567890',
        );

        self::assertCount(2, $spyLogger->records());
        self::assertCount(1, $spyLogger->records(LogType::Request));
        self::assertCount(1, $spyLogger->records(LogType::Response));
    }

    public function testSharedLogging(): void
    {
        $spyLogger = new SpyLogger();
        $mock = new MockHandler();
        $handlerStack = HandlerStack::create($mock);
        $platform = CanadaPost::devProgram(
            TestValues::USERNAME,
            TestValues::PASSWORD,
            TestValues::CUSTOMER_NUMBER,
            logger: $spyLogger,
            handler: $handlerStack,
        );

        $mock->append(new Response(body: FixtureFile::load('DevProgram/get-tracking-summary.xml')));
        $platform->tracking()->getSummary(
            'ABCDEF1234567890',
        );

        $mock->append(new Response(body: FixtureFile::load('DevProgram/get-rates.xml')));
        $platform->rating()->getRates(
            'H0H0H0',
            new Destination('CA', 'H0H0H0'),
            new Parcel(500),
        );

        $mock->append(new Response(body: FixtureFile::load('DevProgram/get-service-info.xml')));
        $platform->serviceInfo()->getServiceInfo();

        self::assertCount(6, $spyLogger->records());
        self::assertCount(3, $spyLogger->records(LogType::Request));
        self::assertCount(3, $spyLogger->records(LogType::Response));
    }

    /**
     * @return list<PriceQuote>
     */
    private function getRatingResponse(?LoggerInterface $logger = null, int $statusCode = 200): array
    {
        $xml = match ($statusCode) {
            200 => FixtureFile::load('DevProgram/get-rates.xml'),
            400 => FixtureFile::load('DevProgram/error-multiple.xml'),
            default => '',
        };

        $mock = new MockHandler([
            new Response($statusCode, [], $xml),
        ]);
        $handlerStack = HandlerStack::create($mock);

        return CanadaPost::devProgram(
            TestValues::USERNAME,
            TestValues::PASSWORD,
            TestValues::CUSTOMER_NUMBER,
            logger: $logger,
            handler: $handlerStack,
        )->rating()->getRates(
            'H0H0H0',
            new Destination('CA', 'H0H0H0'),
            new Parcel(500),
        );
    }
}
