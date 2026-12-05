<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Tests\Platform\DevPortal;

use GuzzleHttp\Psr7\Response;
use iswilson\CanadaPost\Exception\CanadaPostException;
use iswilson\CanadaPost\Exception\InvalidArgumentException;
use iswilson\CanadaPost\Logging\LogType;
use iswilson\CanadaPost\Platform\DevPortal\DevPortal;
use iswilson\CanadaPost\Platform\Language;
use iswilson\CanadaPost\Rating\Destination;
use iswilson\CanadaPost\Rating\Parcel;
use iswilson\CanadaPost\Tests\Support\Doubles\SpyLogger;
use iswilson\CanadaPost\Tests\Support\FixtureFile;
use iswilson\CanadaPost\Tests\Support\TestValues;
use iswilson\CanadaPost\Tests\Support\Traits\HttpMockHandlerTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(DevPortal::class)]
#[Group('DevPortal')]
final class DevPortalTest extends TestCase
{
    use HttpMockHandlerTrait;

    // region Tests for ::__construct()
    public function testAccessTokenIsRequired(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Access token is a required');
        new DevPortal('    ', TestValues::CUSTOMER_NUMBER, null);
    }

    public function testCustomerNumberIsRequired(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Customer number is a required');
        new DevPortal(TestValues::ACCESS_TOKEN, '    ', null);
    }

    #[DataProvider('getInvalidCustomerNumbers')]
    public function testInvalidCustomerNumbers(string $customerNumber): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Customer number is invalid');
        new DevPortal(TestValues::ACCESS_TOKEN, $customerNumber, null);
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
        new DevPortal(TestValues::ACCESS_TOKEN, TestValues::CUSTOMER_NUMBER, $contractId);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function getInvalidContractIds(): iterable
    {
        yield 'Too long' => ['12345678901'];
        yield 'Has letters' => ['A1B2C3D4'];
    }
    // endregion

    // region Tests for ::__construct() via ::serviceInfo()
    #[DataProvider('getValidAccessTokens')]
    public function testValidAccessTokens(string $accessToken): void
    {
        $json = FixtureFile::load('DevPortal/serviceinfo-v1-shipments-service.json');
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [new Response(body: $json)]);

        (new DevPortal(
            $accessToken,
            TestValues::CUSTOMER_NUMBER,
            null,
            handler: $handlerStack,
        ))->serviceInfo()->getServiceInfo();

        $request = $historyContainer[0]['request'];

        self::assertSame('Bearer ' . $accessToken, $request->getHeaderLine('Authorization'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function getValidAccessTokens(): iterable
    {
        yield 'Base64' => ['dGVzdC10b2tlbg'];
        yield 'Base64 with padding' => ['dGVzdC10b2tlbg=='];
        yield 'Hex' => ['0123456789abcdef'];
        yield 'JWT' => ['eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.c2lnbmF0dXJl'];
        yield 'RFC 6750 example' => ['mF_9.B5f-4.1JqM'];
    }

    #[DataProvider('getInvalidAccessTokens')]
    public function testInvalidAccessTokens(string $accessToken): void
    {
        $json = FixtureFile::load('DevPortal/serviceinfo-v1-shipments-service.json');
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [new Response(body: $json)]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Access token contains invalid characters');
        (new DevPortal(
            $accessToken,
            TestValues::CUSTOMER_NUMBER,
            null,
            handler: $handlerStack,
        ))->serviceInfo()->getServiceInfo();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function getInvalidAccessTokens(): iterable
    {
        yield 'Control character' => ["abc\x01def"];
        yield 'Double quote' => ['abc"def'];
        yield 'Equals in middle' => ['abc=def'];
        yield 'Newline' => ["abc\ndef"];
        yield 'Non-ASCII' => ['abcédef'];
        yield 'Space' => ['abc def'];
    }

    public function testAccessTokenIsNotLogged(): void
    {
        $spyLogger = new SpyLogger();
        $json = FixtureFile::load('DevPortal/serviceinfo-v1-shipments-service.json');
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [new Response(body: $json)]);

        (new DevPortal(
            TestValues::ACCESS_TOKEN,
            TestValues::CUSTOMER_NUMBER,
            null,
            logger: $spyLogger,
            handler: $handlerStack,
        ))->serviceInfo()->getServiceInfo();

        self::assertCount(2, $spyLogger->records());
        foreach ($spyLogger->records() as $record) {
            self::assertStringNotContainsString(TestValues::ACCESS_TOKEN, $record->message);
        }
    }
    // endregion

    // region Tests for ::__construct() via client methods
    public function testSharedLogging(): void
    {
        $spyLogger = new SpyLogger();
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(body: FixtureFile::load('DevPortal/rating-v1-prices.json')),
            new Response(body: FixtureFile::load('DevPortal/tracking-v1-pins.json')),
            new Response(body: FixtureFile::load('DevPortal/serviceinfo-v1-shipments-service.json')),
        ]);

        $platform = new DevPortal(
            TestValues::ACCESS_TOKEN,
            TestValues::CUSTOMER_NUMBER,
            null,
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
            new Response(body: FixtureFile::load('DevPortal/rating-v1-prices.json')),
            new Response(body: FixtureFile::load('DevPortal/tracking-v1-pins.json')),
            new Response(body: FixtureFile::load('DevPortal/serviceinfo-v1-shipments-service.json')),
        ]);

        $platform = ($language === null)
            ? new DevPortal(TestValues::ACCESS_TOKEN, TestValues::CUSTOMER_NUMBER, null, handler: $handlerStack)
            : new DevPortal(
                TestValues::ACCESS_TOKEN,
                TestValues::CUSTOMER_NUMBER,
                null,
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

    // region Tests for ::getAccessToken()
    public function testClientIdIsRequired(): void
    {
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [new Response()]);
        try {
            DevPortal::getAccessToken('', TestValues::CLIENT_SECRET, handler: $handlerStack);
            self::fail('Expected InvalidArgumentException exception to be thrown.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('Client ID is a required', $e->getMessage());
            self::assertCount(0, $historyContainer);
        }
    }

    public function testClientSecretIsRequired(): void
    {
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [new Response()]);
        try {
            DevPortal::getAccessToken(TestValues::CLIENT_ID, '', handler: $handlerStack);
            self::fail('Expected InvalidArgumentException exception to be thrown.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('Client secret is a required', $e->getMessage());
            self::assertCount(0, $historyContainer);
        }
    }

    public function testRequest(): void
    {
        $json = FixtureFile::load('DevPortal/oauth2-token.json');
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [new Response(body: $json)]);

        DevPortal::getAccessToken(TestValues::CLIENT_ID, TestValues::CLIENT_SECRET, handler: $handlerStack);

        $request = $historyContainer[0]['request'];

        self::assertSame('POST', $request->getMethod());
        self::assertStringEndsWith('/oauth2/token', $request->getUri()->getPath());
        self::assertSame('application/json', $request->getHeaderLine('Accept'));
        self::assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));

        parse_str((string) $request->getBody(), $params);

        self::assertSame([
            'scope' => 'merchant',
            'grant_type' => 'client_credentials',
            'client_id' => TestValues::CLIENT_ID,
            'client_secret' => TestValues::CLIENT_SECRET,
        ], $params);
    }

    public function testTimeoutParameterIsPassed(): void
    {
        $json = FixtureFile::load('DevPortal/oauth2-token.json');
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [new Response(body: $json)]);

        DevPortal::getAccessToken(TestValues::CLIENT_ID, TestValues::CLIENT_SECRET, 5.0, handler: $handlerStack);

        self::assertSame(5.0, $historyContainer[0]['options']['timeout']);
    }

    public function testResult(): void
    {
        $json = FixtureFile::load('DevPortal/oauth2-token.json');
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [new Response(body: $json)]);

        $token = DevPortal::getAccessToken(TestValues::CLIENT_ID, TestValues::CLIENT_SECRET, handler: $handlerStack);

        self::assertSame(TestValues::ACCESS_TOKEN, $token->token);
        self::assertFalse($token->isExpired());
    }

    public function testError(): void
    {
        $json = FixtureFile::load('DevPortal/error-oauth.json');
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [new Response(401, body: $json)]);

        try {
            DevPortal::getAccessToken(TestValues::CLIENT_ID, TestValues::CLIENT_SECRET, handler: $handlerStack);
            self::fail('Expected CanadaPostException exception to be thrown.');
        } catch (CanadaPostException $e) {
            self::assertSame(401, $e->httpStatusCode);
            self::assertSame('Canada Post API request failed (test).', $e->getMessage());
        }
    }
    // endregion

    // region Tests for ::rating()
    public function testCustomerNumberAndContractIdAreNormalizedAndPresent(): void
    {
        $json = FixtureFile::load('DevPortal/rating-v1-prices.json');
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [new Response(body: $json)]);

        (new DevPortal(
            TestValues::ACCESS_TOKEN,
            '  ' . TestValues::CUSTOMER_NUMBER . '   ',
            '  ' . TestValues::CONTRACT_ID . '   ',
            handler: $handlerStack,
        ))->rating()->getRates('H0H0H0', new Destination('AQ'), new Parcel(500));

        $requestBody = (string) $historyContainer[0]['request']->getBody();

        self::assertStringContainsString('"customerNumber":"' . TestValues::CUSTOMER_NUMBER . '"', $requestBody);
        self::assertStringContainsString('"contractId":"' . TestValues::CONTRACT_ID . '"', $requestBody);
    }

    #[DataProvider('getEmptyOrNullContractIds')]
    public function testContractIdIsAbsentIfEmptyOrNull(?string $contractId): void
    {
        $json = FixtureFile::load('DevPortal/rating-v1-prices.json');
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [new Response(body: $json)]);

        (new DevPortal(
            TestValues::ACCESS_TOKEN,
            TestValues::CUSTOMER_NUMBER,
            $contractId,
            handler: $handlerStack,
        ))->rating()->getRates('H0H0H0', new Destination('AQ'), new Parcel(500));

        $requestBody = (string) $historyContainer[0]['request']->getBody();

        self::assertStringNotContainsString('"contractId"', $requestBody);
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

    public function testRatingRequestBodyIsRedactedInLog(): void
    {
        $spyLogger = new SpyLogger();
        $json = FixtureFile::load('DevPortal/rating-v1-prices.json');
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [new Response(body: $json)]);

        (new DevPortal(
            TestValues::ACCESS_TOKEN,
            TestValues::CUSTOMER_NUMBER,
            null,
            logger: $spyLogger,
            handler: $handlerStack,
        ))->rating()->getRates('H0H0H0', new Destination('CA', 'K1A0B1'), new Parcel(500));

        $message = $spyLogger->sole(LogType::Request)->message;

        self::assertStringContainsString('"postalCode":"[REDACTED]"', $message);
        self::assertStringNotContainsString('K1A0B1', $message);
    }
    // endregion
}
