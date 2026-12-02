<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Tests\Platform\DevPortal;

use GuzzleHttp\Psr7\Response;
use iswilson\CanadaPost\Exception\CanadaPostException;
use iswilson\CanadaPost\Exception\InvalidArgumentException;
use iswilson\CanadaPost\Platform\DevPortal\AccessToken;
use iswilson\CanadaPost\Tests\Support\FixtureFile;
use iswilson\CanadaPost\Tests\Support\JsonFixture;
use iswilson\CanadaPost\Tests\Support\TestValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccessToken::class)]
#[Group('DevPortal')]
final class AccessTokenTest extends TestCase
{
    // region Tests for ::fromResponse()
    public function testValidResponse(): void
    {
        $json = FixtureFile::load('DevPortal/oauth2-token.json');
        $now = new \DateTimeImmutable();
        $token = AccessToken::fromResponse(new Response(body: $json), $now);

        self::assertEquals(new AccessToken(TestValues::ACCESS_TOKEN, $now->add(new \DateInterval('PT3600S'))), $token);
    }

    public function testLowercaseTokenType(): void
    {
        $json = JsonFixture::withFieldEqualTo(FixtureFile::load('DevPortal/oauth2-token.json'), 'bearer', 'token_type');
        $now = new \DateTimeImmutable();
        $token = AccessToken::fromResponse(new Response(body: $json), $now);

        self::assertEquals(new AccessToken(TestValues::ACCESS_TOKEN, $now->add(new \DateInterval('PT3600S'))), $token);
    }

    #[DataProvider('getInvalidResponses')]
    public function testInvalidResponse(string $json, string $expectedExceptionMessage): void
    {
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage($expectedExceptionMessage);
        AccessToken::fromResponse(new Response(body: $json));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function getInvalidResponses(): iterable
    {
        $json = FixtureFile::load('DevPortal/oauth2-token.json');
        yield 'Missing token type' => [JsonFixture::withoutField($json, 'token_type'), 'unsupported token type'];
        yield 'Invalid token type' => [
            JsonFixture::withFieldEqualTo($json, 'test', 'token_type'),
            'unsupported token type',
        ];
        yield 'Missing access token' => [
            JsonFixture::withoutField($json, 'access_token'),
            'required structure is missing',
        ];
        yield 'Empty access token' => [JsonFixture::withFieldEqualTo($json, '', 'access_token'), 'empty token.'];
        yield 'Missing expires in' => [JsonFixture::withoutField($json, 'expires_in'), 'empty token expiration'];
        yield 'Empty expires in' => [JsonFixture::withFieldEqualTo($json, '', 'expires_in'), 'empty token expiration'];
    }
    // endregion

    // region Tests for ::isExpired()
    public function testInvalidMarginValue(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('can not be negative');
        (new AccessToken(TestValues::ACCESS_TOKEN, new \DateTimeImmutable()))->isExpired(marginSeconds: -1);
    }

    public function testValidTokenExpiry(): void
    {
        $now = new \DateTimeImmutable();
        $expiry = $now->add(new \DateInterval('PT40S'));
        $token = new AccessToken(TestValues::ACCESS_TOKEN, $expiry);

        self::assertFalse($token->isExpired($now));
        self::assertTrue($token->isExpired($now, 45));
        self::assertFalse($token->isExpired($now, 0));
        self::assertTrue($token->isExpired($expiry, 0));
    }
    // endregion
}
