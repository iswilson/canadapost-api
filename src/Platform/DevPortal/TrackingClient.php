<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Platform\DevPortal;

use iswilson\CanadaPost\Exception\CanadaPostException;
use iswilson\CanadaPost\Exception\InvalidArgumentException;
use iswilson\CanadaPost\Exception\NotFoundException;
use iswilson\CanadaPost\Platform\Transport;
use iswilson\CanadaPost\Tracking\DeliveryOptionCompleted;
use iswilson\CanadaPost\Tracking\PinSummary;
use iswilson\CanadaPost\Tracking\TrackingClientInterface;

/**
 * Tracking client for Canada Post Developer Portal (JSON).
 */
final readonly class TrackingClient implements TrackingClientInterface
{
    public function __construct(
        private Transport $transport,
    ) {}

    public function getSummary(string $pin): PinSummary
    {
        $pin = self::normalizePin($pin);

        $response = $this->transport->send(
            'GET',
            sprintf('tracking/v1/pins/%s/summaries', rawurlencode($pin)),
            [
                'Accept' => 'application/json',
                'Accept-Language' => 'en-CA',
            ],
        );

        try {
            $data = JsonResponse::toItems($response, 'pin');
        } catch (CanadaPostException $e) {
            if ($e->hasErrorCode('004')) {
                throw new NotFoundException(
                    'Canada Post API has no tracking history for the PIN.',
                    $e->errors,
                    $e->httpStatusCode,
                    $e,
                );
            }
            throw $e;
        }

        $pinSummaries = self::parseTrackingSummary($data);
        if ($pinSummaries === []) {
            throw new CanadaPostException('Canada Post API returned an empty tracking summary.');
        }

        return $pinSummaries[0];
    }

    /**
     * Parse a JSON response into an array of PinSummary.
     *
     * @param list<array<string, mixed>> $data
     *
     * @return list<PinSummary>
     *
     * @throws CanadaPostException
     */
    private static function parseTrackingSummary(array $data): array
    {
        $pinSummaries = [];

        foreach ($data as $summary) {
            if (isset($summary['error'])) {
                throw new CanadaPostException('Canada Post API returned an error for the PIN.');
            }

            $pin = JsonResponse::extractText($summary, 'pin');
            if ($pin === null) {
                throw new CanadaPostException('Canada Post API returned an empty PIN.');
            }

            $pinSummaries[] = new PinSummary(
                pin: $pin,
                originPostalId: JsonResponse::extractText($summary, 'originPostalId'),
                destinationPostalId: JsonResponse::extractText($summary, 'destinationPostalId'),
                destinationProvince: JsonResponse::extractText($summary, 'destinationProvince'),
                serviceName: JsonResponse::extractText($summary, 'serviceName'),
                mailedOnDate: JsonResponse::extractIsoDateTime($summary, 'mailedOnDate'),
                expectedDeliveryDate: JsonResponse::extractIsoDateTime($summary, 'expectedDeliveryDate'),
                actualDeliveryDate: JsonResponse::extractIsoDateTime($summary, 'actualDeliveryDate'),
                deliveryOptionCompletedInd: DeliveryOptionCompleted::tryFrom(
                    JsonResponse::extractText($summary, 'deliveryOptionCompletedInd') ?? '',
                ),
                eventDateTime: JsonResponse::extractDateTime($summary, 'eventDateTime', '!Ymd:His'),
                eventDescription: JsonResponse::extractText($summary, 'eventDescription'),
                attemptedDate: JsonResponse::extractIsoDateTime($summary, 'attemptedDate'),
                eventType: JsonResponse::extractText($summary, 'eventType'),
                eventLocation: JsonResponse::extractText($summary, 'eventLocation'),
            );
        }

        return $pinSummaries;
    }

    private static function normalizePin(string $pin): string
    {
        // Remove leading/trailing whitespace + convert to uppercase.
        $pin = strtoupper(trim($pin));

        // Must be 12, 13 or 16 letters + digits.
        if (preg_match('/^([A-Z0-9]{12,13}|[A-Z0-9]{16})$/', $pin) !== 1) {
            throw new InvalidArgumentException('Invalid PIN, expected 12, 13 or 16 characters.');
        }

        return $pin;
    }
}
