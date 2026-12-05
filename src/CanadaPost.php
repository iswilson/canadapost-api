<?php

declare(strict_types=1);

namespace iswilson\CanadaPost;

use iswilson\CanadaPost\Exception\CanadaPostException;
use iswilson\CanadaPost\Exception\InvalidArgumentException;
use iswilson\CanadaPost\Platform\DevPortal\AccessToken;
use iswilson\CanadaPost\Platform\DevPortal\DevPortal;
use iswilson\CanadaPost\Platform\DevProgram\DevProgram;
use iswilson\CanadaPost\Platform\Language;
use Psr\Log\LoggerInterface;

/**
 * Create clients for Canada Post platforms.
 */
final class CanadaPost
{
    /**
     * Prevent instantiation. This class only provides static methods.
     */
    private function __construct() {}

    /**
     * Canada Post Developer Program (XML).
     *
     * @param string $username
     *   Developer Program API user ID.
     * @param string $password
     *   Developer Program API password.
     * @param string $customerNumber
     *   Customer number of the owner of the mail (mailed on behalf of
     *   customer).
     * @param string|null $contractId
     *   Optional contract ID for commercial customers.
     * @param bool $sandbox
     *   Platform environment, default to sandbox/development.
     * @param LoggerInterface|null $logger
     *   Optional logging interface.
     * @param float|null $timeout
     *   Total timeout of the request in seconds (default 30).
     * @param Language $language
     *   Language preference (default English).
     * @param callable|null $handler
     *   Internal: Optional Guzzle handler for tests.
     *
     * @return DevProgram
     *
     * @throws InvalidArgumentException
     */
    public static function devProgram(
        string $username,
        #[\SensitiveParameter]
        string $password,
        string $customerNumber,
        ?string $contractId = null,
        bool $sandbox = true,
        Language $language = Language::English,
        ?LoggerInterface $logger = null,
        ?float $timeout = null,
        ?callable $handler = null,
    ): DevProgram {
        return new DevProgram(
            username: $username,
            password: $password,
            customerNumber: $customerNumber,
            contractId: $contractId,
            sandbox: $sandbox,
            logger: $logger,
            timeout: $timeout,
            language: $language,
            handler: $handler,
        );
    }

    /**
     * Canada Post Developer Portal (JSON).
     *
     * @param string $accessToken
     *   Developer Portal access token obtained via ::getDevPortalAccessToken().
     * @param string $customerNumber
     *   Customer number of the owner of the mail (mailed on behalf of
     *   customer).
     * @param string|null $contractId
     *   Optional contract ID for commercial customers.
     * @param LoggerInterface|null $logger
     *   Optional logging interface.
     * @param float|null $timeout
     *   Total timeout of the request in seconds (default 30).
     * @param Language $language
     *   Language preference (default English).
     * @param callable|null $handler
     *   Internal: Optional Guzzle handler for tests.
     *
     * @return DevPortal
     *
     * @throws InvalidArgumentException
     */
    public static function devPortal(
        #[\SensitiveParameter]
        string $accessToken,
        string $customerNumber,
        ?string $contractId = null,
        Language $language = Language::English,
        ?LoggerInterface $logger = null,
        ?float $timeout = null,
        ?callable $handler = null,
    ): DevPortal {
        return new DevPortal(
            accessToken: $accessToken,
            customerNumber: $customerNumber,
            contractId: $contractId,
            logger: $logger,
            timeout: $timeout,
            language: $language,
            handler: $handler,
        );
    }

    /**
     * Fetch access token for Canada Post Developer Portal (JSON).
     *
     * @param string $clientId
     *   Developer Portal app client id.
     * @param string $clientSecret
     *   Developer Portal app client secret.
     * @param float|null $timeout
     *   Total timeout of the request in seconds (default 30).
     * @param callable|null $handler
     *   Internal: Optional Guzzle handler for tests.
     *
     * @return AccessToken
     *
     * @throws CanadaPostException
     * @throws InvalidArgumentException
     */
    public static function getDevPortalAccessToken(
        string $clientId,
        #[\SensitiveParameter]
        string $clientSecret,
        ?float $timeout = null,
        ?callable $handler = null,
    ): AccessToken {
        return DevPortal::getAccessToken(
            clientId: $clientId,
            clientSecret: $clientSecret,
            timeout: $timeout,
            handler: $handler,
        );
    }
}
