<?php

declare(strict_types=1);

namespace iswilson\CanadaPost\Tests\Platform\DevProgram;

use GuzzleHttp\Psr7\Response;
use iswilson\CanadaPost\Exception\InvalidArgumentException;
use iswilson\CanadaPost\Platform\DevProgram\DevProgram;
use iswilson\CanadaPost\Rating\Destination;
use iswilson\CanadaPost\Rating\Parcel;
use iswilson\CanadaPost\Tests\Support\FixtureFile;
use iswilson\CanadaPost\Tests\Support\TestValues;
use iswilson\CanadaPost\Tests\Support\Traits\HttpMockHandlerTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

#[CoversClass(DevProgram::class)]
#[Group('DevProgram')]
final class DevProgramTest extends TestCase
{
    use HttpMockHandlerTrait;

    public function testUsernameIsRequired(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Username is a required');
        new DevProgram('', TestValues::PASSWORD, TestValues::CUSTOMER_NUMBER, null, true);
    }

    public function testPasswordIsRequired(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Password is a required');
        new DevProgram(TestValues::USERNAME, '', TestValues::CUSTOMER_NUMBER, null, true);
    }

    public function testCustomerNumberIsRequired(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Customer number is a required');
        new DevProgram(TestValues::USERNAME, TestValues::PASSWORD, '', null, true);
    }

    #[DataProvider('getInvalidCustomerNumbers')]
    public function testInvalidCustomerNumbers(string $customerNumber): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Customer number is invalid');
        new DevProgram(TestValues::USERNAME, TestValues::PASSWORD, $customerNumber, null, true);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function getInvalidCustomerNumbers(): iterable
    {
        yield 'Too long' => ['12345678901'];
        yield 'Has letters' => ['A1B2C3D4'];
    }

    #[DataProvider('getInvalidContractIds')]
    public function testInvalidContractId(string $contractId): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Contract ID is invalid');
        new DevProgram(TestValues::USERNAME, TestValues::PASSWORD, TestValues::CUSTOMER_NUMBER, $contractId, true);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function getInvalidContractIds(): iterable
    {
        yield 'Too long' => ['09876543210'];
        yield 'Has letters' => ['A1B2C3D4'];
    }

    public function testCredentialsAreTrimmedAndPresent(): void
    {
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(body: FixtureFile::load('DevProgram/get-rates.xml')),
        ]);

        $platform = new DevProgram(
            ' ' . TestValues::USERNAME . ' ',
            ' ' . TestValues::PASSWORD . ' ',
            TestValues::CUSTOMER_NUMBER,
            null,
            true,
            handler: $handlerStack,
        );
        $request = $this->getSentRequest($platform, $historyContainer);

        self::assertSame(
            'Basic ' . base64_encode(TestValues::USERNAME . ':' . TestValues::PASSWORD),
            $request->getHeaderLine('Authorization'),
        );
    }

    public function testCustomerNumberAndContractIdAreTrimmedAndPresent(): void
    {
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(body: FixtureFile::load('DevProgram/get-rates.xml')),
        ]);

        $platform = new DevProgram(
            TestValues::USERNAME,
            TestValues::PASSWORD,
            '  ' . TestValues::CUSTOMER_NUMBER . '   ',
            '  ' . TestValues::CONTRACT_ID . '   ',
            true,
            handler: $handlerStack,
        );
        $request = $this->getSentRequest($platform, $historyContainer);

        $body = new \DOMDocument();
        $body->loadXML((string) $request->getBody());
        self::assertSame(
            TestValues::CUSTOMER_NUMBER,
            $body->getElementsByTagName('customer-number')->item(0)?->textContent,
        );
        self::assertSame(
            TestValues::CONTRACT_ID,
            $body->getElementsByTagName('contract-id')->item(0)?->textContent,
        );
    }

    #[DataProvider('getEmptyOrNullContractIds')]
    public function testContractIdIsAbsentIfEmptyOrNull(?string $contractId): void
    {
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(body: FixtureFile::load('DevProgram/get-rates.xml')),
        ]);

        $platform = new DevProgram(
            TestValues::USERNAME,
            TestValues::PASSWORD,
            TestValues::CUSTOMER_NUMBER,
            $contractId,
            true,
            handler: $handlerStack,
        );
        $request = $this->getSentRequest($platform, $historyContainer);

        $body = new \DOMDocument();
        $body->loadXML((string) $request->getBody());
        self::assertSame(0, $body->getElementsByTagName('contract-id')->length);
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function getEmptyOrNullContractIds(): iterable
    {
        yield 'Empty' => [''];
        yield 'Null' => [null];
        yield 'All spaces' => ['   '];
    }

    public function testSandboxModeUsesCorrectHost(): void
    {
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(body: FixtureFile::load('DevProgram/get-rates.xml')),
        ]);

        $platform = new DevProgram(
            TestValues::USERNAME,
            TestValues::PASSWORD,
            TestValues::CUSTOMER_NUMBER,
            null,
            true,
            handler: $handlerStack,
        );
        $request = $this->getSentRequest($platform, $historyContainer);

        self::assertSame('ct.soa-gw.canadapost.ca', $request->getUri()->getHost());
    }

    public function testProductionModeUsesCorrectHost(): void
    {
        $historyContainer = [];
        $handlerStack = $this->handlerStack($historyContainer, [
            new Response(body: FixtureFile::load('DevProgram/get-rates.xml')),
        ]);

        $platform = new DevProgram(
            TestValues::USERNAME,
            TestValues::PASSWORD,
            TestValues::CUSTOMER_NUMBER,
            null,
            false,
            handler: $handlerStack,
        );
        $request = $this->getSentRequest($platform, $historyContainer);

        self::assertSame('soa-gw.canadapost.ca', $request->getUri()->getHost());
    }

    /**
     * @param list<array{
     *     request: RequestInterface,
     *     response: ResponseInterface|null,
     *     error: mixed,
     *     options: array<string, mixed>,
     * }> $historyContainer
     *   Passed by reference, filled by getRates().
     */
    private function getSentRequest(DevProgram $platform, array &$historyContainer): RequestInterface
    {
        $platform
            ->rating()
            ->getRates('H0H0H0', new Destination('CA', 'H0H0H0'), new Parcel(500));

        return $historyContainer[0]['request'];
    }
}
