<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Rating;

use iswilson\CanadaPost\Exception\InvalidArgumentException;

/**
 * Defines a Canada Post shipment option.
 */
final readonly class ShipmentOption
{
    public const array CODES = [
        'SO'   => 'Signature option',
        'COV'  => 'Coverage',
        'COD'  => 'Collect on delivery',
        'PA18' => 'Proof of age required (18 years)',
        'PA19' => 'Proof of age required (19 years)',
        'PA21' => 'Proof of age required (21 years)',
        'HFP'  => 'Card for pick-up',
        'DNS'  => 'Do not safe drop',
        'LAD'  => 'Leave at door - do not card',
    ];

    public const array AMOUNT_REQUIRED = [
        'COV',
        'COD',
    ];

    /** Conflicts for each option code. */
    public const array CONFLICTS = [
        'SO' => ['LAD'],
        'COV' => [],
        'COD' => ['LAD'],
        'PA18' => ['DNS', 'LAD', 'PA19', 'PA21'],
        'PA19' => ['DNS', 'LAD', 'PA18', 'PA21'],
        'PA21' => ['DNS', 'LAD', 'PA18', 'PA19'],
        'HFP' => ['DNS', 'LAD'],
        'DNS' => ['HFP', 'LAD', 'PA18', 'PA19', 'PA21'],
        'LAD' => ['COD', 'DNS', 'HFP', 'PA18', 'PA19', 'PA21', 'SO'],
    ];

    /** Canada Post option code. */
    public string $code;

    /**
     * @throws InvalidArgumentException
     */
    public function __construct(
        string $code,
        /** COV/COD amount in cents (required for COV/COD). */
        public ?int $amountCents = null,
    ) {
        // Convert code to uppercase and remove leading/trailing whitespace.
        $this->code = strtoupper(trim($code));

        // Check if code is in list of valid codes.
        if (!array_key_exists($this->code, self::CODES)) {
            throw new InvalidArgumentException(sprintf(
                'Unsupported option code. Supported options are: %s.',
                implode(', ', array_keys(self::CODES)),
            ));
        }

        // Check if code is allowed to have an amount.
        if ($this->amountCents !== null && !in_array($this->code, self::AMOUNT_REQUIRED, true)) {
            throw new InvalidArgumentException(sprintf(
                'Amount is unsupported for option code: %s.',
                $this->code,
            ));
        }

        // Check if code requires an amount.
        if ($this->amountCents === null && in_array($this->code, self::AMOUNT_REQUIRED, true)) {
            throw new InvalidArgumentException(sprintf(
                'Amount is required for option code: %s.',
                $this->code,
            ));
        }

        // Check if amount is outside of min/max.
        if ($this->amountCents !== null && ($this->amountCents < 1 || $this->amountCents > 99999999)) {
            throw new InvalidArgumentException(sprintf(
                'Amount for "%s" option must be between 1 and 99,999,999 cents ($0.01 to $999,999.99).',
                $this->code,
            ));
        }
    }

    /**
     * Dedupe provided shipment option list.
     *
     * @param list<ShipmentOption> $options
     *
     * @return list<ShipmentOption>
     *   Supplied list minus duplicates.
     *
     * @throws InvalidArgumentException
     *   When duplicate options have different amounts.
     */
    public static function unique(array $options): array
    {
        $uniqueOptions = [];

        foreach ($options as $option) {
            if (
                array_key_exists($option->code, $uniqueOptions)
                && $uniqueOptions[$option->code]->amountCents !== $option->amountCents
            ) {
                throw new InvalidArgumentException(sprintf(
                    'Option "%s" appears twice with differing amounts.',
                    $option->code,
                ));
            }
            $uniqueOptions[$option->code] = $option;
        }

        return array_values($uniqueOptions);
    }

    /**
     * Check supplied list for option codes that can not be submitted together.
     *
     * @param list<ShipmentOption> $options
     *
     * @return list<ShipmentOption>
     *   Supplied list (unchanged).
     *
     * @throws InvalidArgumentException
     *   When options conflict.
     */
    public static function checkConflicts(array $options): array
    {
        $messages = [];

        $optionCodes = array_map(function (ShipmentOption $option): string {
            return $option->code;
        }, $options);

        foreach ($optionCodes as $optionCode) {
            $conflicts = array_diff(
                // Conflicts for current option code vs all supplied codes.
                array_intersect(self::CONFLICTS[$optionCode], $optionCodes),
                // Already reported.
                array_keys($messages),
            );

            if ($conflicts !== []) {
                $messages[$optionCode] = sprintf(
                    'The %s option conflicts with the %s option(s).',
                    $optionCode,
                    implode(', ', $conflicts),
                );
            }
        }

        if ($messages !== []) {
            throw new InvalidArgumentException(implode(' ', $messages));
        }

        return $options;
    }
}
