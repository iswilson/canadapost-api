<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Tests\Platform\DevPortal;

use GuzzleHttp\Psr7\Response;
use iswilson\CanadaPost\Exception\CanadaPostException;
use iswilson\CanadaPost\Platform\DevPortal\JsonResponse;
use iswilson\CanadaPost\Tests\Support\FixtureFile;
use iswilson\CanadaPost\Tests\Support\JsonFixture;
use iswilson\CanadaPost\Tests\Support\TestValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(JsonResponse::class)]
#[Group('DevPortal')]
final class JsonResponseTest extends TestCase
{
    private const string TEST_JSON = <<<'JSON'
        {
            "pin": "ABCDEF1234567890",
            "serviceName": "Xpresspost",
            "mailedOnDate": "2026-12-22",
            "eventDateTime": "2026-12-25T07:00:00.000Z"
        }
    JSON;

    // region Tests for ::toItem()
    public function testToItemWithValidResponse(): void
    {
        $json = FixtureFile::load('DevPortal/oauth2-token.json');
        $item = JsonResponse::toItem(new Response(body: $json), 'access_token');

        self::assertSame(TestValues::ACCESS_TOKEN, $item['access_token']);
    }

    public function testToItemWithValidResponseMissingKey(): void
    {
        $json = FixtureFile::load('DevPortal/oauth2-token.json');
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('structure is missing');
        JsonResponse::toItem(new Response(body: $json), 'not_found');
    }

    public function testToItemWithValidListResponse(): void
    {
        $json = FixtureFile::load('DevPortal/rating-v1-prices.json');
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('structure is missing');
        JsonResponse::toItem(new Response(body: $json), 'serviceCode');
    }
    // endregion

    // region Tests for ::toItems()
    public function testToItemsWithValidResponse(): void
    {
        $json = FixtureFile::load('DevPortal/rating-v1-prices.json');
        $items = JsonResponse::toItems(new Response(body: $json), 'serviceCode');

        self::assertCount(2, $items);
        self::assertSame('DOM.EP', $items[0]['serviceCode']);
    }

    public function testToItemsWithValidEmptyResponse(): void
    {
        $items = JsonResponse::toItems(new Response(body: '[]'), 'serviceCode');

        self::assertCount(0, $items);
    }

    public function testToItemsWithValidResponseMissingKey(): void
    {
        $json = <<<'JSON'
            [
                { "name": "TEST1", "description": "Test item 1" },
                { "description": "Test item 2" },
                { "name": "TEST3", "description": "Test item 3" }
            ]
        JSON;

        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('structure is missing');
        JsonResponse::toItems(new Response(body: $json), 'name');
    }

    public function testToItemsWithValidSingleObject(): void
    {
        $json = <<<'JSON'
            {
                "name": "TEST1",
                "description": "Test item 1"
            }
        JSON;

        $items = JsonResponse::toItems(new Response(body: $json), 'name');

        self::assertCount(1, $items);
        self::assertSame('TEST1', $items[0]['name']);
    }

    public function testToItemsWithSingleObjectMissingKey(): void
    {
        $json = <<<'JSON'
            {
                "description": "Test item 1"
            }
        JSON;

        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('structure is missing');
        JsonResponse::toItems(new Response(body: $json), 'name');
    }
    // endregion

    // region Tests for ::toArray() via ::toItem()
    public function testToArrayWithEmptyResponse(): void
    {
        try {
            JsonResponse::toItem(new Response(400, body: ''), 'test');
            self::fail('Expected CanadaPostException exception to be thrown.');
        } catch (CanadaPostException $e) {
            self::assertSame(400, $e->httpStatusCode);
            self::assertStringContainsString('empty response', $e->getMessage());
        }
    }

    #[DataProvider('getInvalidJsonResponses')]
    public function testToArrayWithInvalidJsonResponse(string $json): void
    {
        try {
            JsonResponse::toItem(new Response(400, body: $json), 'test');
            self::fail('Expected CanadaPostException exception to be thrown.');
        } catch (CanadaPostException $e) {
            self::assertSame(400, $e->httpStatusCode);
            self::assertStringContainsString('invalid JSON', $e->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function getInvalidJsonResponses(): iterable
    {
        yield 'Null' => ['null'];
        yield 'Not JSON' => ['not a json response'];
        yield 'Boolean' => ['true'];
    }

    public function testToArrayWithErrorResponse(): void
    {
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('request failed');
        JsonResponse::toItem(new Response(
            body: FixtureFile::load('DevPortal/error-validation.json'),
        ), 'test');
    }

    public function testToArrayWithNonSuccessHttpCodeResponse(): void
    {
        $json = FixtureFile::load('DevPortal/oauth2-token.json');
        try {
            JsonResponse::toItem(new Response(202, body: $json), 'access_token');
            self::fail('Expected CanadaPostException exception to be thrown.');
        } catch (CanadaPostException $e) {
            self::assertSame(202, $e->httpStatusCode);
            self::assertStringContainsString('request failed', $e->getMessage());
        }
    }
    // endregion

    // region Tests for ::parseErrorMessages() via ::toItem()
    public function testMultipleErrorMessages(): void
    {
        $json = FixtureFile::load('DevPortal/error-validation.json');
        try {
            JsonResponse::toItem(new Response(400, body: $json), 'test');
            self::fail('Expected CanadaPostException exception to be thrown.');
        } catch (CanadaPostException $e) {
            self::assertSame(400, $e->httpStatusCode);
            self::assertCount(3, $e->errors);
            self::assertTrue($e->hasErrorCode('TEST3'));
            self::assertTrue($e->hasErrorCode('TEST2'));
            self::assertTrue($e->hasErrorCode('TEST1'));
            self::assertStringContainsString('TEST3, TEST2, TEST1', $e->getMessage());
        }
    }

    public function testGatewayErrorMessage(): void
    {
        $json = FixtureFile::load('DevPortal/error-gateway.json');
        try {
            JsonResponse::toItem(new Response(401, body: $json), 'test');
            self::fail('Expected CanadaPostException exception to be thrown.');
        } catch (CanadaPostException $e) {
            self::assertSame(401, $e->httpStatusCode);
            self::assertCount(1, $e->errors);
            self::assertTrue($e->hasErrorCode('401'));
            self::assertSame('TEST1: Test error.', $e->errors[0]['message']);
        }
    }

    public function testOauthErrorMessage(): void
    {
        $json = FixtureFile::load('DevPortal/error-oauth.json');
        try {
            JsonResponse::toItem(new Response(401, body: $json), 'test');
            self::fail('Expected CanadaPostException exception to be thrown.');
        } catch (CanadaPostException $e) {
            self::assertSame(401, $e->httpStatusCode);
            self::assertCount(1, $e->errors);
            self::assertTrue($e->hasErrorCode('test'));
            self::assertSame('Test error', $e->errors[0]['message']);
        }
    }

    public function testEmptyErrorMessages(): void
    {
        $json = <<<'JSON'
            {
                "title": "Validation failed",
                "detail": "Errors occurred while processing the request.",
                "errors": []
            }
        JSON;

        try {
            JsonResponse::toItem(new Response(400, body: $json), 'test');
            self::fail('Expected CanadaPostException exception to be thrown.');
        } catch (CanadaPostException $e) {
            self::assertCount(0, $e->errors);
            self::assertStringContainsString('no error code', $e->getMessage());
        }
    }

    #[DataProvider('getMalformedErrorMessages')]
    public function testMalformedErrorMessages(string $json): void
    {
        try {
            JsonResponse::toItem(new Response(400, body: $json), 'test');
            self::fail('Expected CanadaPostException exception to be thrown.');
        } catch (CanadaPostException $e) {
            self::assertCount(0, $e->errors);
            self::assertStringContainsString('no error code', $e->getMessage());
            self::assertStringContainsString('request failed', $e->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function getMalformedErrorMessages(): iterable
    {
        yield 'Flat' => ['{"errors":"test"}'];
        yield 'Array' => ['{"errors":["test"]}'];
    }

    public function testNoErrorsFoundInValidItemsResponse(): void
    {
        $json = FixtureFile::load('DevPortal/rating-v1-prices.json');
        $errors = JsonResponse::parseErrorMessages(JsonFixture::load($json));

        self::assertCount(0, $errors);
    }
    // endregion

    // region Tests for ::extractText()
    #[DataProvider('getValidExtractTextValues')]
    public function testExtractTextWithValidValue(mixed $value, ?string $expectedValue): void
    {
        $json = JsonFixture::withFieldEqualTo(self::TEST_JSON, $value, 'serviceName');
        $text = JsonResponse::extractText(JsonFixture::load($json), 'serviceName');

        self::assertSame($expectedValue, $text);
    }

    /**
     * @return iterable<string, array{mixed, string|null}>
     */
    public static function getValidExtractTextValues(): iterable
    {
        yield 'Has whitespace' => ['  Testing   ', 'Testing'];
        yield 'Integer' => [1234567890123456, '1234567890123456'];
        yield 'Null' => [null, null];
    }

    #[DataProvider('getInvalidExtractTextValues')]
    public function testExtractTextWithInvalidValue(mixed $value): void
    {
        $json = JsonFixture::withFieldEqualTo(self::TEST_JSON, $value, 'serviceName');
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('invalid text value');
        JsonResponse::extractText(JsonFixture::load($json), 'serviceName');
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function getInvalidExtractTextValues(): iterable
    {
        yield 'Float' => [3.14];
        yield 'Array' => [['invalid' => 'value']];
        yield 'Boolean' => [true];
    }

    public function testExtractTextWithEmptyField(): void
    {
        $json = JsonFixture::withEmptyField(self::TEST_JSON, 'serviceName');
        $text = JsonResponse::extractText(JsonFixture::load($json), 'serviceName');

        self::assertNull($text);
    }

    public function testExtractTextWithMissingField(): void
    {
        $json = JsonFixture::withoutField(self::TEST_JSON, 'serviceName');
        $text = JsonResponse::extractText(JsonFixture::load($json), 'serviceName');

        self::assertNull($text);
    }
    // endregion

    // region Tests for ::extractInt()
    #[DataProvider('getValidExtractIntValues')]
    public function testExtractIntWithValidValue(mixed $value, int $expectedValue): void
    {
        $json = JsonFixture::withFieldEqualTo(self::TEST_JSON, $value, 'pin');
        $int = JsonResponse::extractInt(JsonFixture::load($json), 'pin');

        self::assertSame($expectedValue, $int);
    }

    /**
     * @return iterable<string, array{mixed, int}>
     */
    public static function getValidExtractIntValues(): iterable
    {
        yield 'Integer' => [1234567890123456, 1234567890123456];
        yield 'Integer string' => ['1234567890123456', 1234567890123456];
    }

    #[DataProvider('getInvalidExtractIntValues')]
    public function testExtractIntWithInvalidValue(mixed $value): void
    {
        $json = JsonFixture::withFieldEqualTo(self::TEST_JSON, $value, 'pin');
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('invalid number');
        JsonResponse::extractInt(JsonFixture::load($json), 'pin');
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function getInvalidExtractIntValues(): iterable
    {
        yield 'Negative' => [-1];
        yield 'String' => ['h'];
    }

    public function testExtractIntWithEmptyField(): void
    {
        $json = JsonFixture::withEmptyField(self::TEST_JSON, 'pin');
        $int = JsonResponse::extractInt(JsonFixture::load($json), 'pin');

        self::assertNull($int);
    }

    public function testExtractIntWithMissingField(): void
    {
        $json = JsonFixture::withoutField(self::TEST_JSON, 'pin');
        $int = JsonResponse::extractInt(JsonFixture::load($json), 'pin');

        self::assertNull($int);
    }
    // endregion

    // region Tests for ::extractNumber()
    #[DataProvider('getValidExtractNumberValues')]
    public function testExtractNumberWithValidValue(mixed $value, float|int|null $expectedValue): void
    {
        $json = JsonFixture::withFieldEqualTo(self::TEST_JSON, $value, 'pin');
        $number = JsonResponse::extractNumber(JsonFixture::load($json), 'pin');

        self::assertSame($expectedValue, $number);
    }

    /**
     * @return iterable<string, array{mixed, float|int|null}>
     */
    public static function getValidExtractNumberValues(): iterable
    {
        yield 'Integer' => [1234, 1234];
        yield 'Float' => [12.34, 12.34];
        yield 'Null' => [null, null];
    }

    #[DataProvider('getInvalidExtractNumberValues')]
    public function testExtractNumberWithInvalidValue(mixed $value): void
    {
        $json = JsonFixture::withFieldEqualTo(self::TEST_JSON, $value, 'pin');
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('invalid number');
        JsonResponse::extractNumber(JsonFixture::load($json), 'pin');
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function getInvalidExtractNumberValues(): iterable
    {
        yield 'String' => ['12.34'];
        yield 'Boolean' => [true];
        yield 'Array' => [['invalid' => 'value']];
    }

    public function testExtractNumberWithEmptyField(): void
    {
        $json = JsonFixture::withEmptyField(self::TEST_JSON, 'pin');
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('invalid number');
        JsonResponse::extractNumber(JsonFixture::load($json), 'pin');
    }

    public function testExtractNumberWithMissingField(): void
    {
        $json = JsonFixture::withoutField(self::TEST_JSON, 'pin');
        $number = JsonResponse::extractNumber(JsonFixture::load($json), 'pin');

        self::assertNull($number);
    }
    // endregion

    // region Tests for ::extractDateTime()
    #[DataProvider('getValidDateTimes')]
    public function testExtractDateTimeWithValidDateTime(string $dateTime, \DateTimeImmutable $expectedDateTime): void
    {
        $json = JsonFixture::withFieldEqualTo(self::TEST_JSON, $dateTime, 'eventDateTime');
        $result = JsonResponse::extractDateTime(JsonFixture::load($json), 'eventDateTime');

        self::assertInstanceOf(\DateTimeImmutable::class, $result);
        self::assertSame(
            $expectedDateTime->format(\DateTimeInterface::ATOM),
            $result->format(\DateTimeInterface::ATOM),
        );
    }

    /**
     * @return iterable<string, array{string, \DateTimeImmutable}>
     */
    public static function getValidDateTimes(): iterable
    {
        yield 'Short date' => [
            '2026-12-25',
            new \DateTimeImmutable('2026-12-25T00:00:00-00:00'),
        ];
        yield 'Compact datetime' => [
            '20261225:123456',
            new \DateTimeImmutable('2026-12-25T12:34:56-00:00'),
        ];
        yield 'Negative time offset' => [
            '2026-11-20T20:00:00-05:00',
            new \DateTimeImmutable('2026-11-20T20:00:00-05:00'),
        ];
        yield 'Positive time offset' => [
            '2026-11-20T20:00:00+05:00',
            new \DateTimeImmutable('2026-11-20T20:00:00+05:00'),
        ];
        yield 'UTC zero offset' => [
            '2026-11-20T20:00:00+00:00',
            new \DateTimeImmutable('2026-11-20T20:00:00+00:00'),
        ];
        yield 'UTC Zulu offset' => [
            '2026-11-20T20:00:00Z',
            new \DateTimeImmutable('2026-11-20T20:00:00+00:00'),
        ];
        yield 'UTC Zulu offset midnight' => [
            '2026-11-20T00:00:00Z',
            new \DateTimeImmutable('2026-11-20T00:00:00+00:00'),
        ];
        yield 'UTC with milliseconds' => [
            '2026-11-20T20:00:00.500+00:00',
            new \DateTimeImmutable('2026-11-20T20:00:00+00:00'),
        ];
        yield 'UTC Zulu with milliseconds' => [
            '2026-11-20T20:00:00.500Z',
            new \DateTimeImmutable('2026-11-20T20:00:00+00:00'),
        ];
    }

    public function testExtractDateTimeWithEmptyField(): void
    {
        $json = JsonFixture::withEmptyField(self::TEST_JSON, 'eventDateTime');
        $dateTime = JsonResponse::extractDateTime(JsonFixture::load($json), 'eventDateTime');

        self::assertNull($dateTime);
    }

    public function testExtractDateTimeWithMissingField(): void
    {
        $json = JsonFixture::withoutField(self::TEST_JSON, 'eventDateTime');
        $dateTime = JsonResponse::extractDateTime(JsonFixture::load($json), 'eventDateTime');

        self::assertNull($dateTime);
    }

    #[DataProvider('getInvalidDateTimes')]
    public function testExtractDateTimeWithInvalidDateTime(string $dateTime): void
    {
        $json = JsonFixture::withFieldEqualTo(self::TEST_JSON, $dateTime, 'eventDateTime');
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('invalid date');
        JsonResponse::extractDateTime(JsonFixture::load($json), 'eventDateTime');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function getInvalidDateTimes(): iterable
    {
        yield 'February with 30 days' => ['2026-02-30'];
        yield 'February with 30 days (ISO)' => ['2026-02-30T20:00:00-05:00'];
        yield 'Invalid time' => ['20260201:999999'];
        yield 'Malformed' => ['not a date'];
        yield 'Missing seconds' => ['2026-12-25T12:34'];
    }
    // endregion

    // region Tests for ::extractValue() via ::extractText()
    public function testMissingKeysParam(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('At least one key is required');
        JsonResponse::extractText(['test' => 'value']);
    }

    public function testMalformedPath(): void
    {
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('returned an invalid value for test_level_2');
        JsonResponse::extractText([
            'test_level_1' => [
                'test_level_2' => 'test_level_3',
            ],
        ], 'test_level_1', 'test_level_2', 'test_level_3');
    }
    // endregion
}
