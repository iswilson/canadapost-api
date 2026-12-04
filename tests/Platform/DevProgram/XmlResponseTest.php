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
    public function testExtractTextIsTrimmed(): void
    {
        $text = XmlResponse::extractText($this->element('  ON   '), 'test');

        self::assertSame('ON', $text);
    }

    public function testExtractTextWithEmptyElement(): void
    {
        $text = XmlResponse::extractText($this->element(''), 'test');

        self::assertNull($text);
    }

    public function testExtractTextWithMissingElement(): void
    {
        $text = XmlResponse::extractText($this->element(), 'test');

        self::assertNull($text);
    }
    // endregion

    // region Tests for ::extractTextOrEmpty()
    public function testExtractTextOrEmptyIsTrimmed(): void
    {
        $text = XmlResponse::extractTextOrEmpty($this->element('  ON   '), 'test');

        self::assertSame('ON', $text);
    }

    public function testExtractTextOrEmptyWithEmptyElement(): void
    {
        $text = XmlResponse::extractTextOrEmpty($this->element(''), 'test');

        self::assertSame('', $text);
    }

    public function testExtractTextOrEmptyWithMissingElement(): void
    {
        $text = XmlResponse::extractTextOrEmpty($this->element(), 'test');

        self::assertNull($text);
    }
    // endregion

    // region Tests for ::extractInt()
    public function testExtractIntWithValidNumber(): void
    {
        $int = XmlResponse::extractInt($this->element('5'), 'test');

        self::assertSame(5, $int);
    }

    public function testExtractIntWithInvalidNumber(): void
    {
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('invalid number');
        XmlResponse::extractInt($this->element('H'), 'test');
    }

    public function testExtractIntWithEmptyElement(): void
    {
        $int = XmlResponse::extractInt($this->element(''), 'test');

        self::assertNull($int);
    }

    public function testExtractIntWithMissingElement(): void
    {
        $int = XmlResponse::extractInt($this->element(), 'test');

        self::assertNull($int);
    }
    // endregion

    // region Tests for ::extractDateTime()
    public function testExtractDateTimeWithValidDateTime(): void
    {
        $datetime = XmlResponse::extractDateTime($this->element('2026-12-25'), 'test');

        self::assertEquals(new \DateTimeImmutable('2026-12-25', new \DateTimeZone('UTC')), $datetime);
    }

    public function testExtractDateTimeWithMalformedDate(): void
    {
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('malformed date');
        XmlResponse::extractDateTime($this->element('not-a-date'), 'test');
    }

    public function testExtractDateTimeWithInvalidDate(): void
    {
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('invalid date');
        XmlResponse::extractDateTime($this->element('2026-02-30'), 'test');
    }

    public function testExtractDateTimeWithInvalidDateTime(): void
    {
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('invalid date');
        XmlResponse::extractDateTime($this->element('2026-02-01:999999'), 'test', '!Y-m-d:His');
    }

    public function testExtractDateTimeWithEmptyElement(): void
    {
        $datetime = XmlResponse::extractDateTime($this->element(''), 'test');

        self::assertNull($datetime);
    }

    public function testExtractDateTimeWithMissingElement(): void
    {
        $datetime = XmlResponse::extractDateTime($this->element(), 'test');

        self::assertNull($datetime);
    }
    // endregion

    // region Tests for ::extractIsoDateTime()
    #[DataProvider('getValidISODateTimes')]
    public function testExtractIsoDateTimeWithValidISODateTime(
        string $dateTime,
        \DateTimeImmutable $expectedDateTime,
    ): void {
        $result = XmlResponse::extractIsoDateTime($this->element($dateTime), 'test');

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

    public function testExtractIsoDateTimeWithEmptyElement(): void
    {
        $result = XmlResponse::extractIsoDateTime($this->element(''), 'test');

        self::assertNull($result);
    }

    public function testExtractIsoDateTimeWithMissingElement(): void
    {
        $result = XmlResponse::extractIsoDateTime($this->element(), 'test');

        self::assertNull($result);
    }

    public function testExtractIsoDateTimeWithMalformedISODateTime(): void
    {
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('malformed date');
        XmlResponse::extractIsoDateTime($this->element('not a date'), 'test');
    }

    public function testExtractIsoDateTimeWithInvalidISODateTime(): void
    {
        $this->expectException(CanadaPostException::class);
        $this->expectExceptionMessage('invalid date');
        XmlResponse::extractIsoDateTime($this->element('2026-02-30T20:00:00+05:00'), 'test');
    }
    // endregion

    /**
     * Build DOMElement that wraps a single child (or none if value is null).
     */
    private function element(?string $value = null, string $name = 'test'): \DOMElement
    {
        $childElement = ($value === null) ? '' : "<$name>$value</$name>";

        return XmlFixture::loadFirstElement("<test-wrapper>{$childElement}</test-wrapper>", 'test-wrapper');
    }
}
