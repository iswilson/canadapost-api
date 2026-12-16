<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Tests\Rating;

use iswilson\CanadaPost\Exception\InvalidArgumentException;
use iswilson\CanadaPost\Rating\ShipmentOption;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShipmentOption::class)]
#[Group('Rating')]
final class ShipmentOptionTest extends TestCase
{
    // region Tests for ::__construct()
    #[DataProvider('getValidCodes')]
    public function testValidCodes(string $code, string $expectedCode): void
    {
        $shipmentOption = new ShipmentOption($code);

        self::assertSame($expectedCode, $shipmentOption->code);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function getValidCodes(): iterable
    {
        yield 'Normal' => ['SO', 'SO'];
        yield 'Lowercase' => ['so', 'SO'];
        yield 'With spaces' => ['  SO   ', 'SO'];
    }

    public function testInvalidCode(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported option code');
        new ShipmentOption('test');
    }

    #[DataProvider('getCodesWithAmountUnsupported')]
    public function testAmountUnsupported(string $code): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Amount is unsupported');
        new ShipmentOption($code, 100);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function getCodesWithAmountUnsupported(): iterable
    {
        yield 'Signature option' => ['SO'];
        yield 'Proof of age required (18 years)' => ['PA18'];
        yield 'Proof of age required (19 years)' => ['PA19'];
        yield 'Proof of age required (21 years)' => ['PA21'];
        yield 'Card for pick-up' => ['HFP'];
        yield 'Do not safe drop' => ['DNS'];
        yield 'Leave at door - do not card' => ['LAD'];
    }

    #[DataProvider('getCodesWithAmountRequired')]
    public function testAmountRequired(string $code): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Amount is required');
        new ShipmentOption($code);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function getCodesWithAmountRequired(): iterable
    {
        yield 'Coverage' => ['COV'];
        yield 'Collect on delivery' => ['COD'];
    }

    public function testMinMaxAmounts(): void
    {
        $shipmentOption = new ShipmentOption('COV', 1);

        self::assertSame('COV', $shipmentOption->code);
        self::assertSame(1, $shipmentOption->amountCents);

        $shipmentOption = new ShipmentOption('COV', 99999999);

        self::assertSame('COV', $shipmentOption->code);
        self::assertSame(99999999, $shipmentOption->amountCents);
    }

    #[DataProvider('getInvalidAmounts')]
    public function testInvalidAmounts(int $amount): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('option must be between');
        new ShipmentOption('COV', $amount);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function getInvalidAmounts(): iterable
    {
        yield 'Zero' => [0];
        yield 'Negative' => [-1];
        yield 'Over maximum' => [100000000];
    }
    // endregion

    // region Tests for ::unique()
    public function testDedupeWithDuplicates(): void
    {
        $codes = ShipmentOption::unique([
            new ShipmentOption('COV', 100),
            new ShipmentOption('cov', 100),
            new ShipmentOption('SO'),
            new ShipmentOption('so'),
        ]);

        self::assertCount(2, $codes);
        self::assertEquals(new ShipmentOption('COV', 100), $codes[0]);
        self::assertEquals(new ShipmentOption('SO'), $codes[1]);
    }

    public function testDedupeWithDuplicatesDifferentAmounts(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('appears twice with differing amounts');
        ShipmentOption::unique([
            new ShipmentOption('COV', 100),
            new ShipmentOption('COV', 200),
        ]);
    }
    // endregion

    // region Tests for ::checkConflicts
    /**
     * @param list<ShipmentOption> $codes
     */
    #[DataProvider('getCompatibleCodes')]
    public function testCompatibleCodes(array $codes): void
    {
        self::assertSame($codes, ShipmentOption::checkConflicts($codes));
    }

    /**
     * @return iterable<string, array{list<ShipmentOption>}>
     */
    public static function getCompatibleCodes(): iterable
    {
        yield 'No options' => [[]];
        yield 'Single option' => [[new ShipmentOption('LAD')]];
        yield 'Proof of age with signature' => [[new ShipmentOption('PA18'), new ShipmentOption('SO')]];
        yield 'Signature, coverage and do not safe drop' => [[
            new ShipmentOption('SO'),
            new ShipmentOption('COV', 1),
            new ShipmentOption('DNS'),
        ]];
        yield 'Collect on delivery with card for pick-up' => [[
            new ShipmentOption('COD', 1),
            new ShipmentOption('HFP'),
        ]];
        yield 'Duplicate codes' => [[new ShipmentOption('SO'), new ShipmentOption('SO')]];
    }

    #[DataProvider('getConflictingOptionCombinations')]
    public function testOptionCodeConflictsThrowAnException(ShipmentOption $code, ShipmentOption $conflict): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(sprintf(
            'The %s option conflicts with the %s option(s)',
            $code->code,
            $conflict->code,
        ));
        ShipmentOption::checkConflicts([$code, $conflict]);
    }

    /**
     * @return iterable<string, array{ShipmentOption, ShipmentOption}>
     */
    public static function getConflictingOptionCombinations(): iterable
    {
        foreach (ShipmentOption::CONFLICTS as $code => $conflicts) {
            foreach ($conflicts as $conflict) {
                yield sprintf('%s with %s', $code, $conflict) => [
                    new ShipmentOption(
                        $code,
                        in_array($code, ShipmentOption::AMOUNT_REQUIRED, true) ? 1 : null,
                    ),
                    new ShipmentOption(
                        $conflict,
                        in_array($conflict, ShipmentOption::AMOUNT_REQUIRED, true) ? 1 : null,
                    ),
                ];
            }
        }
    }

    public function testMultipleOptionCodeConflictsThrowAnException(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The PA18 option conflicts with the PA19, PA21 option(s)');
        ShipmentOption::checkConflicts([
            new ShipmentOption('PA18'),
            new ShipmentOption('PA19'),
            new ShipmentOption('PA21'),
        ]);
    }
    // endregion
}
