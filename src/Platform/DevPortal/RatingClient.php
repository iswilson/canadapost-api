<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Platform\DevPortal;

use iswilson\CanadaPost\Exception\CanadaPostException;
use iswilson\CanadaPost\Exception\InvalidArgumentException;
use iswilson\CanadaPost\Platform\Transport;
use iswilson\CanadaPost\Rating\Destination;
use iswilson\CanadaPost\Rating\Parcel;
use iswilson\CanadaPost\Rating\PriceQuote;
use iswilson\CanadaPost\Rating\RatingClientInterface;
use iswilson\CanadaPost\Rating\ShipmentOption;

/**
 * Rating client for Canada Post Developer Portal (JSON).
 *
 * @internal
 */
final readonly class RatingClient implements RatingClientInterface
{
    public function __construct(
        private Transport $transport,
        private string    $customerNumber,
        private ?string   $contractId = null,
    ) {}

    public function getRates(
        string              $originPostalCode,
        Destination         $destination,
        Parcel              $parcel,
        array               $shipmentOptions = [],
        array               $serviceCodes = [],
        ?\DateTimeImmutable $expectedMailingDate = null,
    ): array {
        $payload = $this->buildRequestJson(
            Destination::normalizeCanadianPostalCode($originPostalCode),
            $destination,
            $parcel,
            ShipmentOption::unique($shipmentOptions),
            $this->parseServiceCodes($serviceCodes),
            $expectedMailingDate,
        );

        $response = $this->transport->send(
            'POST',
            'rating/v1/prices',
            [
                'Accept-Language' => 'en-CA',
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ],
            $payload,
        );

        $data = JsonResponse::toItems($response, 'serviceCode');

        return self::parsePriceQuotes($data);
    }

    /**
     * @param list<ShipmentOption> $shipmentOptions
     * @param list<string> $serviceCodes
     *
     * @return string
     */
    private function buildRequestJson(
        string              $originPostalCode,
        Destination         $destination,
        Parcel              $parcel,
        array               $shipmentOptions,
        array               $serviceCodes,
        ?\DateTimeImmutable $expectedMailingDate,
    ): string {
        $data = [];

        // Customer number.
        $data['customerNumber'] = $this->customerNumber;

        // Contract ID if provided.
        if ($this->contractId !== null) {
            $data['contractId'] = $this->contractId;
        }

        // Expected mailing date.
        if ($expectedMailingDate !== null) {
            $data['expectedMailingDate'] = $expectedMailingDate->format('Y-m-d');
        }

        // Options.
        if ($shipmentOptions !== []) {
            $data['options'] = [];

            // Option.
            foreach ($shipmentOptions as $shipmentOption) {
                // Option code.
                $option = ['optionCode' => $shipmentOption->code];

                // Option amount.
                if ($shipmentOption->amountCents !== null) {
                    $option['optionAmount'] = self::formatDecimal($shipmentOption->amountCents, 2);
                }

                $data['options'][] = $option;
            }
        }

        // Parcel weight, converted to kilograms.
        $data['parcelCharacteristics'] = ['weight' => self::formatDecimal($parcel->weightGrams, 3)];
        // Parcel dimensions if provided, converted to centimeters.
        if ($parcel->hasDimensions()) {
            $data['parcelCharacteristics']['dimensions'] = [
                'length' => self::formatDecimal($parcel->lengthMm, 1),
                'width' => self::formatDecimal($parcel->widthMm, 1),
                'height' => self::formatDecimal($parcel->heightMm, 1),
            ];
        }

        // Services.
        if ($serviceCodes !== []) {
            $data['services'] = $serviceCodes;
        }

        // Origin postal code.
        $data['originPostalCode'] = $originPostalCode;

        // Destination (Canada / US / International):
        $data['destination'] = [];
        if ($destination->countryCode === 'CA') {
            // Postal code required.
            $data['destination']['domestic'] = [
                'postalCode' => $destination->postalCode
                    ?? throw new \LogicException('Missing postal code.'),
            ];
        } elseif ($destination->countryCode === 'US') {
            // Zip code required.
            $data['destination']['unitedStates'] = [
                'zipCode' => $destination->postalCode
                    ?? throw new \LogicException('Missing zip code.'),
            ];
        } else {
            $data['destination']['international'] = ['countryCode' => $destination->countryCode];
            // Optional postal code.
            if ($destination->postalCode !== null) {
                $data['destination']['international']['postalCode'] = $destination->postalCode;
            }
        }

        try {
            return json_encode($data, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            // This should be unreachable, every value has been validated.
            throw new \LogicException('Failed to encode JSON data.');
        }
    }

    /**
     * Parse a JSON response into an array of PriceQuote.
     *
     * @param list<array<string, mixed>> $data
     *
     * @return list<PriceQuote>
     *
     * @throws CanadaPostException
     */
    private static function parsePriceQuotes(array $data): array
    {
        $priceQuotes = [];
        // Extract price quote data.
        foreach ($data as $item) {
            $serviceCode = JsonResponse::extractText($item, 'serviceCode');
            if ($serviceCode === null) {
                throw new CanadaPostException('Canada Post API returned an empty service code.');
            }

            $serviceName = JsonResponse::extractText($item, 'serviceName');
            if ($serviceName === null) {
                throw new CanadaPostException('Canada Post API returned an empty service name.');
            }

            $priceQuotes[] = new PriceQuote(
                $serviceCode,
                $serviceName,
                self::convertDollarsToCents(
                    JsonResponse::extractNumber($item, 'priceDetails', 'due')
                        ?? throw new CanadaPostException('Canada Post API returned an empty total due amount.'),
                ),
                // Missing (not empty) tax elements should have a default of zero.
                self::convertDollarsToCents(
                    JsonResponse::extractNumber($item, 'priceDetails', 'taxes', 'gst', 'amt') ?? 0,
                ),
                self::convertDollarsToCents(
                    JsonResponse::extractNumber($item, 'priceDetails', 'taxes', 'pst', 'amt') ?? 0,
                ),
                self::convertDollarsToCents(
                    JsonResponse::extractNumber($item, 'priceDetails', 'taxes', 'hst', 'amt') ?? 0,
                ),
                JsonResponse::extractInt($item, 'serviceStandard', 'expectedTransitTime'),
                JsonResponse::extractDateTime($item, 'serviceStandard', 'expectedDeliveryDate'),
            );
        }

        return $priceQuotes;
    }

    /**
     * Helper function to extract the service codes.
     *
     * @param list<string> $serviceCodes
     *   List of service codes.
     *
     * @return list<string>
     *   The list of services to look up.
     */
    private function parseServiceCodes(array $serviceCodes): array
    {
        $services = [];

        foreach ($serviceCodes as $serviceCode) {
            // Convert code to uppercase and remove leading/trailing whitespace.
            $serviceCode = strtoupper(trim($serviceCode));

            // Check if code is in list of valid services.
            if (!array_key_exists($serviceCode, self::SERVICE_CODES)) {
                $message = sprintf(
                    'Unsupported service code. Supported services are: %s',
                    implode(', ', array_keys(self::SERVICE_CODES)),
                );
                throw new InvalidArgumentException($message);
            }
            $services[] = $serviceCode;
        }

        // Dedupe and rekey.
        return array_values(array_unique($services));
    }

    /**
     * @throws InvalidArgumentException
     */
    public static function formatDecimal(int $value, int $decimalPlaces): float
    {
        if ($value < 0) {
            throw new InvalidArgumentException(sprintf(
                'Value must not be negative, got: %d.',
                $value,
            ));
        }
        if ($decimalPlaces < 1) {
            throw new InvalidArgumentException(sprintf(
                'Decimal places must be greater than 0, got: %d.',
                $decimalPlaces,
            ));
        }

        return $value / 10 ** $decimalPlaces;
    }

    /**
     * @throws CanadaPostException
     */
    public static function convertDollarsToCents(float|int $value): int
    {
        // Value must not be negative and maximum 2 decimal places.
        if ($value < 0 || (float) $value !== round($value, 2)) {
            throw new CanadaPostException('Canada Post API returned an invalid dollar amount.');
        }

        return (int) round($value * 100);
    }
}
