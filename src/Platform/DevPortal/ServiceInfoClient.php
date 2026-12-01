<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Platform\DevPortal;

use iswilson\CanadaPost\Exception\CanadaPostException;
use iswilson\CanadaPost\Platform\Transport;
use iswilson\CanadaPost\ServiceInfo\InfoMessage;
use iswilson\CanadaPost\ServiceInfo\ServiceInfoClientInterface;

/**
 * Service Info client for Canada Post Developer Portal (JSON).
 *
 * @internal
 */
final readonly class ServiceInfoClient implements ServiceInfoClientInterface
{
    public function __construct(
        private Transport $transport,
    ) {}

    public function getServiceInfo(): array
    {
        $response = $this->transport->send(
            'GET',
            // The message type is always SO (scheduled outage).
            'serviceinfo/v1/shipments-service?message-type=SO',
            [
                'Accept' => 'application/json',
                'Accept-Language' => 'en-CA',
            ],
        );

        $data = JsonResponse::toItems($response, 'messageType');

        return self::parseInfoMessages($data);
    }

    /**
     * Parse a JSON response into an array of InfoMessage.
     *
     * @param list<array<string, mixed>> $data
     *
     * @return list<InfoMessage>
     *
     * @throws CanadaPostException
     */
    private static function parseInfoMessages(array $data): array
    {
        $infoMessages = [];

        foreach ($data as $message) {
            $messageText = JsonResponse::extractText($message, 'messageText');
            if ($messageText === null) {
                throw new CanadaPostException('Canada Post API returned an empty info message.');
            }

            $fromDateTime = JsonResponse::extractDateTime($message, 'fromDatetime');
            if ($fromDateTime === null) {
                throw new CanadaPostException('Canada Post API returned an empty start date and time.');
            }

            $toDateTime = JsonResponse::extractDateTime($message, 'toDatetime');
            if ($toDateTime === null) {
                throw new CanadaPostException('Canada Post API returned an empty end date and time.');
            }

            $infoMessages[] = new InfoMessage(
                messageText: $messageText,
                fromDateTime: $fromDateTime,
                toDateTime: $toDateTime,
            );
        }

        return $infoMessages;
    }
}
