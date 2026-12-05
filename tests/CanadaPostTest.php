<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Tests;

use GuzzleHttp\Psr7\Response;
use iswilson\CanadaPost\CanadaPost;
use iswilson\CanadaPost\Platform\Language;
use iswilson\CanadaPost\Rating\Destination;
use iswilson\CanadaPost\Rating\Parcel;
use iswilson\CanadaPost\Tests\Support\FixtureFile;
use iswilson\CanadaPost\Tests\Support\TestValues;
use iswilson\CanadaPost\Tests\Support\Traits\HttpMockHandlerTrait;
use iswilson\CanadaPost\Tests\Support\XmlFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(CanadaPost::class)]
#[Group('CanadaPost')]
final class CanadaPostTest extends TestCase
{
    use HttpMockHandlerTrait;

    // region Tests for ::devProgram()
    public function testDevProgramDefaultsToSandbox(): void
    {
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(body: FixtureFile::load('DevProgram/get-service-info.xml')),
        ]);

        CanadaPost::devProgram(
            TestValues::USERNAME,
            TestValues::PASSWORD,
            TestValues::CUSTOMER_NUMBER,
            handler: $handlerStack,
        )->serviceInfo()->getServiceInfo();

        self::assertSame('ct.soa-gw.canadapost.ca', $historyContainer[0]['request']->getUri()->getHost());
    }

    public function testDevProgramArgumentsArePassed(): void
    {
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(body: FixtureFile::load('DevProgram/get-rates.xml')),
        ]);

        CanadaPost::devProgram(
            TestValues::USERNAME,
            TestValues::PASSWORD,
            TestValues::CUSTOMER_NUMBER,
            TestValues::CONTRACT_ID,
            language: Language::French,
            timeout: 5,
            handler: $handlerStack,
        )->rating()->getRates('H0H0H0', new Destination('AQ'), new Parcel(500));

        self::assertSame('fr-CA', $historyContainer[0]['request']->getHeaderLine('Accept-Language'));
        self::assertSame(
            'Basic ' . base64_encode(TestValues::USERNAME . ':' . TestValues::PASSWORD),
            $historyContainer[0]['request']->getHeaderLine('Authorization'),
        );
        self::assertSame(5.0, $historyContainer[0]['options']['timeout']);

        $doc = XmlFixture::load((string) $historyContainer[0]['request']->getBody());

        self::assertSame(
            TestValues::CUSTOMER_NUMBER,
            $doc->getElementsByTagName('customer-number')->item(0)?->textContent,
        );
        self::assertSame(TestValues::CONTRACT_ID, $doc->getElementsByTagName('contract-id')->item(0)?->textContent);
    }
    // endregion

    // region Tests for ::devPortal()
    public function testDevPortalArgumentsArePassed(): void
    {
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(body: FixtureFile::load('DevPortal/rating-v1-prices.json')),
        ]);

        CanadaPost::devPortal(
            TestValues::ACCESS_TOKEN,
            TestValues::CUSTOMER_NUMBER,
            TestValues::CONTRACT_ID,
            language: Language::French,
            timeout: 5,
            handler: $handlerStack,
        )->rating()->getRates('H0H0H0', new Destination('AQ'), new Parcel(500));

        self::assertSame('fr-CA', $historyContainer[0]['request']->getHeaderLine('Accept-Language'));
        self::assertSame(
            'Bearer ' . TestValues::ACCESS_TOKEN,
            $historyContainer[0]['request']->getHeaderLine('Authorization'),
        );
        self::assertSame(5.0, $historyContainer[0]['options']['timeout']);

        $requestBody = (string) $historyContainer[0]['request']->getBody();

        self::assertStringContainsString('"customerNumber":"' . TestValues::CUSTOMER_NUMBER . '"', $requestBody);
        self::assertStringContainsString('"contractId":"' . TestValues::CONTRACT_ID . '"', $requestBody);
    }
    // endregion

    // region Tests for ::getDevPortalAccessToken()
    public function testGetDevPortalAccessTokenArgumentsArePassed(): void
    {
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(body: FixtureFile::load('DevPortal/oauth2-token.json')),
        ]);

        CanadaPost::getDevPortalAccessToken(
            TestValues::CLIENT_ID,
            TestValues::CLIENT_SECRET,
            timeout: 5,
            handler: $handlerStack,
        );

        self::assertSame(5.0, $historyContainer[0]['options']['timeout']);

        $requestBody = (string) $historyContainer[0]['request']->getBody();

        self::assertStringContainsString('client_id=' . TestValues::CLIENT_ID, $requestBody);
        self::assertStringContainsString('client_secret=' . TestValues::CLIENT_SECRET, $requestBody);
    }
    // endregion
}
