<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Tests\Platform\DevProgram;

use GuzzleHttp\Psr7\Response;
use iswilson\CanadaPost\Exception\CanadaPostException;
use iswilson\CanadaPost\Platform\DevProgram\XmlResponse;
use iswilson\CanadaPost\Tests\Support\FixtureFile;
use iswilson\CanadaPost\Tests\Support\XmlFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(XmlResponse::class)]
#[Group('DevProgram')]
final class XmlResponseTest extends TestCase
{
    // region Tests for ::toDOMDocument()
    public function testInternalServerErrorResponse(): void
    {
        try {
            XmlResponse::toDOMDocument(new Response(500, body: ''), 'test');
            self::fail('Expected CanadaPostException exception to be thrown.');
        } catch (CanadaPostException $e) {
            self::assertSame(500, $e->httpStatusCode);
        }
    }

    public function testBadRequestAPIResponse(): void
    {
        $xml = FixtureFile::load('DevProgram/error-multiple.xml');
        try {
            XmlResponse::toDOMDocument(new Response(400, body: $xml), 'test');
            self::fail('Expected CanadaPostException exception to be thrown.');
        } catch (CanadaPostException $e) {
            self::assertSame(400, $e->httpStatusCode);
            self::assertCount(2, $e->errors);
        }
    }

    public function testBadRequestInvalidXmlResponse(): void
    {
        try {
            XmlResponse::toDOMDocument(new Response(400, body: 'this is not an XML string'), 'test');
            self::fail('Expected CanadaPostException exception to be thrown.');
        } catch (CanadaPostException $e) {
            self::assertSame(400, $e->httpStatusCode);
        }
    }

    public function testBadRequestNoXmlResponse(): void
    {
        try {
            XmlResponse::toDOMDocument(new Response(400, body: ''), 'test');
            self::fail('Expected CanadaPostException exception to be thrown.');
        } catch (CanadaPostException $e) {
            self::assertSame(400, $e->httpStatusCode);
        }
    }

    public function testTryAgainLaterResponse(): void
    {
        $xml = <<<'EOF'
            <messages>
                <message>
                    <code>7010</code>
                    <description>Please try again later.</description>
                </message>
            </messages>
        EOF;

        try {
            XmlResponse::toDOMDocument(new Response(202, body: $xml), 'test');
            self::fail('Expected CanadaPostException exception to be thrown.');
        } catch (CanadaPostException $e) {
            self::assertSame(202, $e->httpStatusCode);
            self::assertTrue($e->hasErrorCode('7010'));
        }
    }

    public function testEmptyResponse(): void
    {
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('empty response');
        XmlResponse::toDOMDocument(new Response(body: ''), 'test');
    }

    public function testInvalidResponse(): void
    {
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('invalid XML');
        XmlResponse::toDOMDocument(new Response(body: 'this is not an XML string'), 'test');
    }

    public function testKnownXmlRootElement(): void
    {
        $doc = XmlResponse::toDOMDocument(new Response(body: '<test></test>'), 'test');

        self::assertSame('test', $doc->documentElement?->localName);
    }

    public function testUnknownXmlRootElement(): void
    {
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('returned valid XML but required elements are missing');
        $this->expectExceptionMessage('expected test, got testing');
        XmlResponse::toDOMDocument(new Response(body: '<testing></testing>'), 'test');
    }

    public function testResponseWithMultipleErrorMessages(): void
    {
        try {
            XmlResponse::toDOMDocument(new Response(body: FixtureFile::load('DevProgram/error-multiple.xml')), 'test');
            self::fail('Expected CanadaPostException exception to be thrown.');
        } catch (CanadaPostException $e) {
            self::assertCount(2, $e->errors);
            self::assertTrue($e->hasErrorCode('TEST2'));
            self::assertTrue($e->hasErrorCode('TEST1'));
            self::assertStringContainsString('TEST2, TEST1', $e->getMessage());
        }
    }

    public function testErrorResponseWithNoErrorMessages(): void
    {
        try {
            XmlResponse::toDOMDocument(new Response(body: '<messages></messages>'), 'test');
            self::fail('Expected CanadaPostException exception to be thrown.');
        } catch (CanadaPostException $e) {
            self::assertCount(0, $e->errors);
            self::assertStringContainsString('no error code', $e->getMessage());
        }
    }
    // endregion

    // region Tests for ::extractText()
    public function testExtractedTextIsTrimmed(): void
    {
        $element = XmlFixture::loadFirstElement(<<<'EOF'
            <tracking-summary>
                <pin-summary>
                    <origin-postal-id>  ON   </origin-postal-id>
                </pin-summary>
            </tracking-summary>
        EOF, 'pin-summary');

        $text = XmlResponse::extractText(
            $element,
            'origin-postal-id',
        );

        self::assertSame('ON', $text);
    }

    public function testEmptyElement(): void
    {
        $element = XmlFixture::loadFirstElement(<<<'EOF'
            <tracking-summary>
                <pin-summary>
                    <origin-postal-id></origin-postal-id>
                </pin-summary>
            </tracking-summary>
        EOF, 'pin-summary');

        $text = XmlResponse::extractText(
            $element,
            'origin-postal-id',
        );

        self::assertNull($text);
    }

    public function testMissingElement(): void
    {
        $element = XmlFixture::loadFirstElement(<<<'EOF'
            <tracking-summary>
                <pin-summary>
                    <origin-postal-id></origin-postal-id>
                </pin-summary>
            </tracking-summary>
        EOF, 'pin-summary');

        $text = XmlResponse::extractText(
            $element,
            'destination-postal-id',
        );

        self::assertNull($text);
    }
    // endregion

    // region Tests for ::extractInt()
    public function testInvalidNumber(): void
    {
        $element = XmlFixture::loadFirstElement('<test><integer>H</integer></test>', 'test');
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('invalid number');
        XmlResponse::extractInt($element, 'integer');
    }
    // endregion

    // region Tests for ::extractDateTime()
    public function testMalformedDate(): void
    {
        $element = XmlFixture::loadFirstElement(<<<'EOF'
            <tracking-summary>
                <pin-summary>
                    <mailed-on-date>not a date</mailed-on-date>
                </pin-summary>
            </tracking-summary>
        EOF, 'pin-summary');
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('malformed date');
        XmlResponse::extractDateTime(
            $element,
            'mailed-on-date',
        );
    }

    public function testInvalidDate(): void
    {
        $element = XmlFixture::loadFirstElement(<<<'EOF'
            <tracking-summary>
                <pin-summary>
                    <mailed-on-date>2026-02-30</mailed-on-date>
                </pin-summary>
            </tracking-summary>
        EOF, 'pin-summary');
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('invalid date');
        XmlResponse::extractDateTime(
            $element,
            'mailed-on-date',
        );
    }

    public function testInvalidDateTime(): void
    {
        $element = XmlFixture::loadFirstElement(<<<'EOF'
            <tracking-summary>
                <pin-summary>
                    <event-date-time>2026-02-01:999999</event-date-time>
                </pin-summary>
            </tracking-summary>
        EOF, 'pin-summary');
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('invalid date');
        XmlResponse::extractDateTime(
            $element,
            'event-date-time',
            '!Y-m-d:His',
        );
    }
    // endregion

    // region Tests for ::extractIsoDateTime()
    #[DataProvider('getValidISODateTimes')]
    public function testValidISODateTime(string $dateTime, \DateTimeImmutable $expectedDateTime): void
    {
        $element = XmlFixture::loadFirstElement(
            "<test-wrapper><test>{$dateTime}</test></test-wrapper>",
            'test-wrapper',
        );
        $result = XmlResponse::extractIsoDateTime($element, 'test');

        self::assertInstanceOf(\DateTimeImmutable::class, $result);
        self::assertSame(
            $expectedDateTime->format(\DateTimeInterface::ATOM),
            $result->format(\DateTimeInterface::ATOM),
        );
    }

    /**
     * @return iterable<string, array{string, \DateTimeImmutable}>
     */
    public static function getValidISODateTimes(): iterable
    {
        yield 'Negative time offset' => [
            '2026-11-20T20:00:00-05:00',
            new \DateTimeImmutable('2026-11-20T20:00:00-05:00'),
        ];
        yield 'Positive time offset' => [
            '2026-11-20T20:00:00+05:00',
            new \DateTimeImmutable('2026-11-20T20:00:00+05:00'),
        ];
        yield 'UTC zero offset' => ['2026-11-20T20:00:00+00:00', new \DateTimeImmutable('2026-11-20T20:00:00+00:00')];
        yield 'UTC Zulu offset' => ['2026-11-20T20:00:00Z', new \DateTimeImmutable('2026-11-20T20:00:00+00:00')];
        yield 'UTC with milliseconds' => [
            '2026-11-20T20:00:00.500+00:00',
            new \DateTimeImmutable('2026-11-20T20:00:00+00:00'),
        ];
    }

    public function testISODateTimeElementMissing(): void
    {
        $element = XmlFixture::loadFirstElement("<test-wrapper></test-wrapper>", 'test-wrapper');
        $result = XmlResponse::extractIsoDateTime($element, 'test');

        self::assertNull($result);
    }

    public function testISODateTimeElementEmpty(): void
    {
        $element = XmlFixture::loadFirstElement("<test-wrapper><test></test></test-wrapper>", 'test-wrapper');
        $result = XmlResponse::extractIsoDateTime($element, 'test');

        self::assertNull($result);
    }

    public function testMalformedISODateTime(): void
    {
        $element = XmlFixture::loadFirstElement("<test-wrapper><test>not a date</test></test-wrapper>", 'test-wrapper');
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('malformed date');
        XmlResponse::extractIsoDateTime($element, 'test');
    }

    public function testInvalidISODateTime(): void
    {
        $element = XmlFixture::loadFirstElement(
            "<test-wrapper><test>2026-02-30T20:00:00+05:00</test></test-wrapper>",
            'test-wrapper',
        );
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('invalid date');
        XmlResponse::extractIsoDateTime($element, 'test');
    }
    // endregion
}
