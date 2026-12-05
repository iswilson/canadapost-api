<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Platform\DevPortal;

use iswilson\CanadaPost\Exception\CanadaPostException;
use iswilson\CanadaPost\Exception\InvalidArgumentException;
use iswilson\CanadaPost\Platform\Language;
use iswilson\CanadaPost\Platform\Transport;
use iswilson\CanadaPost\Rating\RatingClientInterface;
use iswilson\CanadaPost\ServiceInfo\ServiceInfoClientInterface;
use iswilson\CanadaPost\Tracking\TrackingClientInterface;
use Psr\Log\LoggerInterface;

/**
 * Canada Post Developer Portal (JSON).
 */
final readonly class DevPortal
{
    public const string BASE_URL = 'https://api.canadapost-postescanada.ca/prod/devportal-portaildesdeveloppeurs/';

    /** Customer number of the owner of the mail (mailed on behalf of customer). */
    private string $customerNumber;

    /** Optional contract ID for commercial customers. */
    private ?string $contractId;

    private Transport $transport;

    /**
     * @internal Use CanadaPost::devPortal().
     *
     * @throws InvalidArgumentException
     */
    public function __construct(
        #[\SensitiveParameter]
        string $accessToken,
        string $customerNumber,
        ?string $contractId,
        ?LoggerInterface $logger = null,
        ?float $timeout = null,
        Language $language = Language::English,
        /** Internal: Optional Guzzle handler for tests. */
        ?callable $handler = null,
    ) {
        // Validate access token.
        $accessToken = trim($accessToken);
        if ($accessToken === '') {
            throw new InvalidArgumentException('Access token is a required field.');
        }
        // @see https://www.rfc-editor.org/rfc/rfc6750.html#section-2.1
        if (preg_match('/^[a-zA-Z0-9\-._~+\/]+=*$/', $accessToken) !== 1) {
            throw new InvalidArgumentException('Access token contains invalid characters.');
        }

        // Validate customer number.
        $this->customerNumber = trim($customerNumber);
        if ($this->customerNumber === '') {
            throw new InvalidArgumentException('Customer number is a required field.');
        }
        if (preg_match('/^[0-9]{1,10}$/', $this->customerNumber) !== 1) {
            throw new InvalidArgumentException('Customer number is invalid, expected 1 to 10 digits.');
        }

        // Clear contract ID if empty.
        $this->contractId = ($contractId === null || trim($contractId) === '') ? null : trim($contractId);
        // Validate contract ID.
        if ($this->contractId !== null && preg_match('/^[0-9]{1,10}$/', $this->contractId) !== 1) {
            throw new InvalidArgumentException('Contract ID is invalid, expected 1 to 10 digits.');
        }

        $this->transport = new Transport(
            self::BASE_URL,
            guzzleOptions: [
                'headers' => [
                    'Accept-Language' => $language->value,
                    'Authorization' => 'Bearer ' . $accessToken,
                ],
                'handler' => $handler,
            ],
            timeout: $timeout,
            logger: $logger,
        );
    }

    /**
     * @internal Use CanadaPost::getDevPortalAccessToken().
     *
     * @throws CanadaPostException
     * @throws InvalidArgumentException
     */
    public static function getAccessToken(
        string $clientId,
        #[\SensitiveParameter]
        string $clientSecret,
        ?float $timeout = null,
        /** Internal: Optional Guzzle handler for tests. */
        ?callable $handler = null,
    ): AccessToken {
        // Validate client ID.
        $clientId = trim($clientId);
        if ($clientId === '') {
            throw new InvalidArgumentException('Client ID is a required field.');
        }

        // Validate client secret.
        $clientSecret = trim($clientSecret);
        if ($clientSecret === '') {
            throw new InvalidArgumentException('Client secret is a required field.');
        }

        $transport = new Transport(
            self::BASE_URL,
            guzzleOptions: [
                'handler' => $handler,
            ],
            timeout: $timeout,
        );

        $response = $transport->send('POST', 'cpc-api-native-oauth-provider/oauth2/token', [
            'Accept' => 'application/json',
            'Content-Type' => 'application/x-www-form-urlencoded',
        ], http_build_query([
            'scope' => 'merchant',
            'grant_type' => 'client_credentials',
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
        ]));

        return AccessToken::fromResponse($response, new \DateTimeImmutable());
    }

    /**
     * Rating endpoint.
     */
    public function rating(): RatingClientInterface
    {
        return new RatingClient($this->transport, $this->customerNumber, $this->contractId);
    }

    /**
     * Tracking endpoint.
     */
    public function tracking(): TrackingClientInterface
    {
        return new TrackingClient($this->transport);
    }

    /**
     * Service Information endpoint.
     */
    public function serviceInfo(): ServiceInfoClientInterface
    {
        return new ServiceInfoClient($this->transport);
    }
}
