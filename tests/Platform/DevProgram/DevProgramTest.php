<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Tests\Platform\DevProgram;

use GuzzleHttp\Psr7\Response;
use iswilson\CanadaPost\Exception\InvalidArgumentException;
use iswilson\CanadaPost\Logging\LogType;
use iswilson\CanadaPost\Platform\DevProgram\DevProgram;
use iswilson\CanadaPost\Platform\Language;
use iswilson\CanadaPost\Rating\Destination;
use iswilson\CanadaPost\Rating\Parcel;
use iswilson\CanadaPost\Tests\Support\Doubles\SpyLogger;
use iswilson\CanadaPost\Tests\Support\FixtureFile;
use iswilson\CanadaPost\Tests\Support\TestValues;
use iswilson\CanadaPost\Tests\Support\Traits\HttpMockHandlerTrait;
use iswilson\CanadaPost\Tests\Support\XmlFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(DevProgram::class)]
#[Group('DevProgram')]
final class DevProgramTest extends TestCase
{
    use HttpMockHandlerTrait;

    // region Tests for ::__construct()
    public function testUsernameIsRequired(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Username is a required');
        new DevProgram('', TestValues::PASSWORD, TestValues::CUSTOMER_NUMBER, null, true);
    }

    public function testPasswordIsRequired(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Password is a required');
        new DevProgram(TestValues::USERNAME, '', TestValues::CUSTOMER_NUMBER, null, true);
    }

    public function testCustomerNumberIsRequired(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Customer number is a required');
        new DevProgram(TestValues::USERNAME, TestValues::PASSWORD, '', null, true);
    }

    #[DataProvider('getInvalidCustomerNumbers')]
    public function testInvalidCustomerNumbers(string $customerNumber): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Customer number is invalid');
        new DevProgram(TestValues::USERNAME, TestValues::PASSWORD, $customerNumber, null, true);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function getInvalidCustomerNumbers(): iterable
    {
        yield 'Too long' => ['12345678901'];
        yield 'Has letters' => ['A1B2C3D4'];
    }

    #[DataProvider('getInvalidContractIds')]
    public function testInvalidContractId(string $contractId): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Contract ID is invalid');
        new DevProgram(TestValues::USERNAME, TestValues::PASSWORD, TestValues::CUSTOMER_NUMBER, $contractId, true);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function getInvalidContractIds(): iterable
    {
        yield 'Too long' => ['09876543210'];
        yield 'Has letters' => ['A1B2C3D4'];
    }
    // endregion

    // region Tests for ::__construct() via client methods
    public function testSharedLogging(): void
    {
        $spyLogger = new SpyLogger();
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(body: FixtureFile::load('DevProgram/get-rates.xml')),
            new Response(body: FixtureFile::load('DevProgram/get-tracking-summary.xml')),
            new Response(body: FixtureFile::load('DevProgram/get-service-info.xml')),
        ]);

        $platform = new DevProgram(
            TestValues::USERNAME,
            TestValues::PASSWORD,
            TestValues::CUSTOMER_NUMBER,
            null,
            true,
            logger: $spyLogger,
            handler: $handlerStack,
        );

        $platform->rating()->getRates('H0H0H0', new Destination('AQ'), new Parcel(500));
        $platform->tracking()->getSummary('ABCDEF1234567890');
        $platform->serviceInfo()->getServiceInfo();

        self::assertCount(6, $spyLogger->records());
        self::assertCount(3, $spyLogger->records(LogType::Request));
        self::assertCount(3, $spyLogger->records(LogType::Response));
    }

    #[DataProvider('getLanguages')]
    public function testLanguageIsSentByAllServices(?Language $language, string $expected): void
    {
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(body: FixtureFile::load('DevProgram/get-rates.xml')),
            new Response(body: FixtureFile::load('DevProgram/get-tracking-summary.xml')),
            new Response(body: FixtureFile::load('DevProgram/get-service-info.xml')),
        ]);

        $platform = ($language === null)
            ? new DevProgram(
                TestValues::USERNAME,
                TestValues::PASSWORD,
                TestValues::CUSTOMER_NUMBER,
                null,
                true,
                handler: $handlerStack,
            )
            : new DevProgram(
                TestValues::USERNAME,
                TestValues::PASSWORD,
                TestValues::CUSTOMER_NUMBER,
                null,
                true,
                language: $language,
                handler: $handlerStack,
            );

        $platform->rating()->getRates('H0H0H0', new Destination('AQ'), new Parcel(500));
        $platform->tracking()->getSummary('ABCDEF1234567890');
        $platform->serviceInfo()->getServiceInfo();

        self::assertCount(3, $historyContainer);
        foreach ($historyContainer as $transaction) {
            self::assertSame($expected, $transaction['request']->getHeaderLine('Accept-Language'));
        }
    }

    /**
     * @return iterable<string, array{?Language, string}>
     */
    public static function getLanguages(): iterable
    {
        yield 'default' => [null, 'en-CA'];
        yield 'English' => [Language::English, 'en-CA'];
        yield 'French' => [Language::French, 'fr-CA'];
    }
    // endregion

    // region Tests for ::rating()
    public function testCredentialsAreNormalizedAndPresent(): void
    {
        $xml = FixtureFile::load('DevProgram/get-rates.xml');
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [new Response(body: $xml)]);

        (new DevProgram(
            ' ' . TestValues::USERNAME . ' ',
            ' ' . TestValues::PASSWORD . ' ',
            TestValues::CUSTOMER_NUMBER,
            null,
            true,
            handler: $handlerStack,
        ))->rating()->getRates('H0H0H0', new Destination('AQ'), new Parcel(500));

        $request = $historyContainer[0]['request'];

        self::assertSame(
            'Basic ' . base64_encode(TestValues::USERNAME . ':' . TestValues::PASSWORD),
            $request->getHeaderLine('Authorization'),
        );
    }

    public function testCustomerNumberAndContractIdAreNormalizedAndPresent(): void
    {
        $xml = FixtureFile::load('DevProgram/get-rates.xml');
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [new Response(body: $xml)]);

        (new DevProgram(
            TestValues::USERNAME,
            TestValues::PASSWORD,
            '  ' . TestValues::CUSTOMER_NUMBER . '   ',
            '  ' . TestValues::CONTRACT_ID . '   ',
            true,
            handler: $handlerStack,
        ))->rating()->getRates('H0H0H0', new Destination('AQ'), new Parcel(500));

        $doc = XmlFixture::load((string) $historyContainer[0]['request']->getBody());

        self::assertSame(
            TestValues::CUSTOMER_NUMBER,
            $doc->getElementsByTagName('customer-number')->item(0)?->textContent,
        );
        self::assertSame(
            TestValues::CONTRACT_ID,
            $doc->getElementsByTagName('contract-id')->item(0)?->textContent,
        );
    }

    #[DataProvider('getEmptyOrNullContractIds')]
    public function testContractIdIsAbsentIfEmptyOrNull(?string $contractId): void
    {
        $xml = FixtureFile::load('DevProgram/get-rates.xml');
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [new Response(body: $xml)]);

        (new DevProgram(
            TestValues::USERNAME,
            TestValues::PASSWORD,
            TestValues::CUSTOMER_NUMBER,
            $contractId,
            true,
            handler: $handlerStack,
        ))->rating()->getRates('H0H0H0', new Destination('AQ'), new Parcel(500));

        $doc = XmlFixture::load((string) $historyContainer[0]['request']->getBody());

        self::assertSame(0, $doc->getElementsByTagName('contract-id')->length);
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function getEmptyOrNullContractIds(): iterable
    {
        yield 'Empty' => [''];
        yield 'Null' => [null];
        yield 'All spaces' => ['   '];
    }

    public function testSandboxModeUsesCorrectHost(): void
    {
        $xml = FixtureFile::load('DevProgram/get-rates.xml');
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [new Response(body: $xml)]);

        (new DevProgram(
            TestValues::USERNAME,
            TestValues::PASSWORD,
            TestValues::CUSTOMER_NUMBER,
            null,
            true,
            handler: $handlerStack,
        ))->rating()->getRates('H0H0H0', new Destination('AQ'), new Parcel(500));

        $request = $historyContainer[0]['request'];

        self::assertSame('ct.soa-gw.canadapost.ca', $request->getUri()->getHost());
    }

    public function testProductionModeUsesCorrectHost(): void
    {
        $xml = FixtureFile::load('DevProgram/get-rates.xml');
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [new Response(body: $xml)]);

        (new DevProgram(
            TestValues::USERNAME,
            TestValues::PASSWORD,
            TestValues::CUSTOMER_NUMBER,
            null,
            false,
            handler: $handlerStack,
        ))->rating()->getRates('H0H0H0', new Destination('AQ'), new Parcel(500));

        $request = $historyContainer[0]['request'];

        self::assertSame('soa-gw.canadapost.ca', $request->getUri()->getHost());
    }

    public function testRatingRequestBodyIsRedactedInLog(): void
    {
        $spyLogger = new SpyLogger();
        $xml = FixtureFile::load('DevProgram/get-rates.xml');
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [new Response(body: $xml)]);

        (new DevProgram(
            TestValues::USERNAME,
            TestValues::PASSWORD,
            TestValues::CUSTOMER_NUMBER,
            null,
            true,
            logger: $spyLogger,
            handler: $handlerStack,
        ))->rating()->getRates('H0H0H0', new Destination('CA', 'K1A0B1'), new Parcel(500));

        $message = $spyLogger->sole(LogType::Request)->message;

        self::assertStringContainsString('<postal-code>[REDACTED]</postal-code>', $message);
        self::assertStringNotContainsString('K1A0B1', $message);
    }
    // endregion
}
