# Canada Post API

[![CI](https://img.shields.io/github/actions/workflow/status/iswilson/canadapost-api/code-quality.yml?branch=main&label=CI&logo=github)](https://github.com/iswilson/canadapost-api/actions/workflows/code-quality.yml)
[![PHPStan level 10](https://img.shields.io/badge/PHPStan-level%2010-brightgreen)](phpstan.neon.dist)
[![Latest version](https://img.shields.io/packagist/v/iswilson/canadapost-api)](https://packagist.org/packages/iswilson/canadapost-api)
[![PHP version](https://img.shields.io/packagist/php-v/iswilson/canadapost-api)](https://packagist.org/packages/iswilson/canadapost-api)
[![License](https://img.shields.io/packagist/l/iswilson/canadapost-api)](LICENSE)

An unofficial PHP library for communicating with Canada Post Web Services.

It currently supports rating, tracking summaries and service information (outage) messages for the following Canada Post platforms:
- **Developer Program:** REST-style API using XML and basic username + password authentication.
- **Developer Portal:** REST API using JSON and OAuth2 access tokens.

## Table Of Contents

1. [Requirements](#requirements)
1. [Installation](#installation)
1. [Usage](#usage)
1. [Credits](#credits)
1. [License](#license)

## Requirements

- PHP 8.3+
- Guzzle 7 / 8
- A Canada Post account + platform credentials:
    - **Developer Program:** API keys from the [main Canada Post Developer Program page](https://www.canadapost-postescanada.ca/information/app/developers/home).
    - **Developer Portal:** Client ID and secret from an app you created in the [Canada Post Developer Portal](https://developer-developpeur.canadapost-postescanada.ca/devportal-portaildesdeveloppeurs/).
- Your Canada Post customer number.

## Installation

Install the library [through composer](http://getcomposer.org):

```shell
composer require iswilson/canadapost-api
```

## Usage

Both platforms share client interfaces and value objects. Clients can be accessed through `CanadaPost`.

### Developer Program (XML)

```php
use iswilson\CanadaPost\CanadaPost;

$canadaPost = CanadaPost::devProgram(
    $username,
    $password,
    customerNumber: '123456789',
    contractId: '987654321', // Optional.
    sandbox: false, // Defaults to true.
);
```

### Developer Portal (JSON)

Access tokens should be requested first and then passed to `CanadaPost::devPortal()`. The same URL is used for production / test, so which one you are on depends on the app credentials you supply.

```php
use iswilson\CanadaPost\CanadaPost;

$accessToken = CanadaPost::getDevPortalAccessToken($clientId, $clientSecret);

$canadaPost = CanadaPost::devPortal(
    $accessToken->token,
    customerNumber: '123456789',
    contractId: '987654321', // Optional.
);
```

Tokens are not stored or refreshed by the library, and should be cached until they expire. Requests using expired tokens will throw a `CanadaPostException` with `$e->httpStatusCode === 401`, if this happens you should request a new token and try again.

### Rating

Pass your mailing scenario through `rating()->getRates()` using the value objects.

```php
use iswilson\CanadaPost\Rating\Destination;
use iswilson\CanadaPost\Rating\Parcel;
use iswilson\CanadaPost\Rating\ShipmentOption;

$quotes = $canadaPost->rating()->getRates(
    originPostalCode: 'K1A0B1',
    destination: new Destination('CA', 'H0H 0H0'),
    parcel: new Parcel(weightGrams: 1500, lengthMm: 300, widthMm: 200, heightMm: 100),
    shipmentOptions: [new ShipmentOption('SO')], // Optional.
    serviceCodes: ['DOM.EP', 'DOM.XP'], // Optional, defaults to all available.
    expectedMailingDate: new \DateTimeImmutable('tomorrow', new \DateTimeZone('America/Toronto')), // Optional.
);

foreach ($quotes as $quote) {
    echo $quote->serviceName . ': ' . $quote->totalDueCents . "\n";
}
```

An array of `PriceQuote` is returned, which contains services, rates, and service standards.

### Tracking

Provide the parcel identification number (PIN) to `tracking()->getSummary()` to get tracking data for the most recent event.

Canada Post doesn't return time zones with dates. The library stores them as UTC, but all date fields represent the local time where the event took place, and should be displayed as-is.

```php
use iswilson\CanadaPost\Exception\NotFoundException;

try {
    $summary = $canadaPost->tracking()->getSummary('1234567890123456');
    echo $summary->eventDescription;
} catch (NotFoundException) {
    // No tracking history for this PIN.
}
```

### Service information

Dates/times for scheduled outages can be queried using `serviceInfo()->getServiceInfo()`. Most of the time this will be empty.

```php
foreach ($canadaPost->serviceInfo()->getServiceInfo() as $message) {
    echo $message->messageText;
}
```

### Logging

A PSR-3 logger can be passed to either platform to log requests and responses. Successful requests are logged at debug and failures are logged at error. Request and responses are logged separately and can be differentiated with `LogType::CONTEXT_KEY`.

The following credentials and customer details are redacted from logs (replaced with `[REDACTED]`):
- HTTP request headers: authorization, cookie, proxy-authorization.
- HTTP response headers: set-cookie.
- HTTP request/response body XML/JSON fields with customer PII:
    - Rating: postal code, zip code.
    - Tracking: destination postal ID, customer reference fields, signatory name (XML only).

### Errors

All exceptions thrown by the library implement `Exception\ExceptionInterface`:
- `Exception\CanadaPostException`: API related, most of the time will be populated with an HTTP status code and/or a list of error messages from the API.
- `Exception\InvalidArgumentException`: invalid inputs before the request was sent.
- `Exception\NotFoundException` (extends `CanadaPostException`): no tracking history for a PIN.

## Credits

Forked from [thejacer87/php-canadapost-api](https://github.com/thejacer87/php-canadapost-api), originally developed by Jace Bennest at Acro Media, which was based on [gabrielbull/php-ups-api](https://github.com/gabrielbull/php-ups-api) by Gabriel Bull.

## License

PHP Canada Post API is licensed under [The MIT License (MIT)](LICENSE).
