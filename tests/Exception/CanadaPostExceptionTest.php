<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Tests\Exception;

use iswilson\CanadaPost\Exception\CanadaPostException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(CanadaPostException::class)]
#[Group('Exception')]
final class CanadaPostExceptionTest extends TestCase
{
    private const array TEST_ERRORS = [
        [
            'code' => 'TEST1',
            'message' => 'Test error number 1.',
        ],
        [
            'code' => '004',
            'message' => 'No Pin History.',
        ],
    ];

    // region Tests for ::__construct()
    public function testValuesArePresent(): void
    {
        $previous = new \InvalidArgumentException('previous exception');
        $exception = new CanadaPostException('test message', self::TEST_ERRORS, 400, $previous);

        self::assertSame('test message', $exception->getMessage());
        self::assertSame(self::TEST_ERRORS, $exception->errors);
        self::assertSame(400, $exception->httpStatusCode);
        self::assertSame($previous, $exception->getPrevious());
    }

    public function testDefaultValues(): void
    {
        $exception = new CanadaPostException('test message');

        self::assertSame([], $exception->errors);
        self::assertNull($exception->httpStatusCode);
        self::assertNull($exception->getPrevious());
    }
    // endregion

    // region Tests for ::hasErrorCode()
    #[DataProvider('getErrorCodes')]
    public function testHasErrorCode(string $code, bool $isExpected): void
    {
        $exception = new CanadaPostException('test message', self::TEST_ERRORS);

        self::assertSame($isExpected, $exception->hasErrorCode($code));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function getErrorCodes(): iterable
    {
        yield 'First' => ['TEST1', true];
        yield 'Second' => ['004', true];
        yield 'Unknown' => ['TEST2', false];
        yield 'No leading zeroes' => ['4', false];
        yield 'Different case' => ['Test1', false];
    }

    public function testHasErrorCodeWithEmptyErrors(): void
    {
        $exception = new CanadaPostException('test message');

        self::assertFalse($exception->hasErrorCode('TEST1'));
    }
    // endregion
}
