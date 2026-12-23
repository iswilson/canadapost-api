<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Platform\DevPortal;

use iswilson\CanadaPost\Exception\CanadaPostException;
use iswilson\CanadaPost\Exception\InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;

/**
 * Defines an access token for Canada Post Developer Portal (JSON).
 */
final readonly class AccessToken
{
    public function __construct(
        #[\SensitiveParameter]
        public string $token,
        public \DateTimeImmutable $expiresAt,
    ) {}

    /**
     * @internal
     *
     * @throws CanadaPostException
     */
    public static function fromResponse(ResponseInterface $response, ?\DateTimeImmutable $now = null): self
    {
        $now = $now ?? new \DateTimeImmutable();
        $data = JsonResponse::toItem($response, 'access_token');

        // Check token type, only "Bearer" is supported.
        $tokenType = JsonResponse::extractText($data, 'token_type') ?? '';
        if (strcasecmp('Bearer', $tokenType) !== 0) {
            throw new CanadaPostException('Canada Post API returned an unsupported token type.');
        }

        $token = JsonResponse::extractText($data, 'access_token')
            ?? throw new CanadaPostException('Canada Post API returned an empty token.');

        // Calculate token expiry datetime.
        $expiresIn = JsonResponse::extractInt($data, 'expires_in')
            ?? throw new CanadaPostException('Canada Post API returned an empty token expiration time.');
        $expiresAt = $now->add(new \DateInterval(sprintf('PT%dS', $expiresIn)));

        return new self($token, $expiresAt);
    }

    /**
     * Check if token is expired.
     *
     * @param \DateTimeImmutable|null $now
     *   Time to compare against (default now).
     * @param int $marginSeconds
     *   Token is considered expired this many seconds early.
     *
     * @throws InvalidArgumentException
     *   When margin is negative.
     */
    public function isExpired(?\DateTimeImmutable $now = null, int $marginSeconds = 30): bool
    {
        $now = $now ?? new \DateTimeImmutable();
        if ($marginSeconds < 0) {
            throw new InvalidArgumentException('Margin (seconds) can not be negative.');
        }

        return $now->add(new \DateInterval(sprintf('PT%dS', $marginSeconds))) >= $this->expiresAt;
    }
}
