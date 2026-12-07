<?php
/**
 * Mollie       https://www.mollie.nl
 *
 * @author      Mollie B.V. <info@mollie.nl>
 * @copyright   Mollie B.V.
 * @license     https://github.com/mollie/PrestaShop/blob/master/LICENSE.md
 *
 * @see        https://github.com/mollie/PrestaShop
 * @codingStandardsIgnoreStart
 */

namespace Mollie\Tests\Unit\Service\Api;

use Mollie\Adapter\ConfigurationAdapter;
use Mollie\Api\Endpoints\PaymentEndpoint;
use Mollie\Api\Exceptions\ApiException;
use Mollie\Api\MollieApiClient;
use Mollie\Config\Config;
use Mollie\Factory\ModuleFactory;
use Mollie\Repository\PaymentMethodRepositoryInterface;
use Mollie\Service\Api\ApiKeyHistoryService;
use Mollie\Service\Api\MollieApiClientProvider;
use Mollie\Service\ApiKeyService;
use Mollie\Utility\ApiKeyReferenceUtility;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class MollieApiClientProviderTest extends TestCase
{
    const CURRENT_KEY = 'test_currentkeyaaaaaaaaaaaaaaaaaaaaaaa';
    const OLD_KEY = 'test_oldkeybbbbbbbbbbbbbbbbbbbbbbbbbbbb';
    const OLD_LIVE_KEY = 'live_oldlivekeycccccccccccccccccccccccc';
    const TRANSACTION_ID = 'tr_testtransaction';

    /** @var ConfigurationAdapter|MockObject */
    private $configuration;

    /** @var ApiKeyService|MockObject */
    private $apiKeyService;

    /** @var PaymentMethodRepositoryInterface|MockObject */
    private $paymentMethodRepository;

    /** @var ApiKeyHistoryService|MockObject */
    private $apiKeyHistoryService;

    /** @var array<string, MollieApiClient|MockObject> */
    private $clients = [];

    /** @var string[] keys whose client can read the transaction */
    private $keysWithAccess = [];

    /** @var string[] keys a payments->get() call was made with */
    private $probedKeys = [];

    /** @var array<string, int> environment each client was built for */
    private $builtEnvironments = [];

    protected function setUp(): void
    {
        $this->configuration = $this->createMock(ConfigurationAdapter::class);
        $this->configuration->method('get')->willReturnCallback(function ($key) {
            if (Config::MOLLIE_ENVIRONMENT === $key) {
                return (string) Config::ENVIRONMENT_TEST;
            }

            return Config::MOLLIE_API_KEY_TEST === $key ? self::CURRENT_KEY : null;
        });

        $this->apiKeyService = $this->createMock(ApiKeyService::class);
        $this->apiKeyService->method('setApiKey')->willReturnCallback(function ($apiKey, $version, $subscription, $environment) {
            $this->builtEnvironments[$apiKey] = $environment;

            return $this->clientFor($apiKey);
        });

        $this->paymentMethodRepository = $this->createMock(PaymentMethodRepositoryInterface::class);
        $this->apiKeyHistoryService = $this->createMock(ApiKeyHistoryService::class);
    }

    public function testOrderMadeWithTheCurrentKeyUsesItWithoutAnApiCall(): void
    {
        $this->givenPayment(ApiKeyReferenceUtility::fromApiKey(self::CURRENT_KEY));
        $this->apiKeyHistoryService->method('findForShop')->willReturn([self::OLD_KEY]);

        $client = $this->createProvider()->getForTransaction(self::TRANSACTION_ID);

        self::assertSame($this->clientFor(self::CURRENT_KEY), $client);
        self::assertSame([], $this->probedKeys);
    }

    public function testOrderMadeWithAKeyRotatedInTheSameProfileAndDeletedInMollieUsesTheCurrentKey(): void
    {
        $this->givenPayment(ApiKeyReferenceUtility::fromApiKey(self::OLD_KEY));
        $this->apiKeyHistoryService->method('findForShop')->willReturn([self::OLD_KEY]);
        $this->keysWithAccess = [self::CURRENT_KEY];
        $this->paymentMethodRepository->expects($this->never())->method('updateApiKeyRef');

        $client = $this->createProvider()->getForTransaction(self::TRANSACTION_ID);

        self::assertSame($this->clientFor(self::CURRENT_KEY), $client);
        self::assertSame([self::CURRENT_KEY], $this->probedKeys);
    }

    public function testOrderMadeWithAKeyOfAnotherProfileUsesTheKeyFromHistory(): void
    {
        $this->givenPayment(ApiKeyReferenceUtility::fromApiKey(self::OLD_KEY));
        $this->apiKeyHistoryService->method('findForShop')->willReturn([self::OLD_KEY]);
        $this->keysWithAccess = [self::OLD_KEY];
        $this->paymentMethodRepository->expects($this->never())->method('updateApiKeyRef');

        $client = $this->createProvider()->getForTransaction(self::TRANSACTION_ID);

        self::assertSame($this->clientFor(self::OLD_KEY), $client);
        self::assertSame([self::CURRENT_KEY, self::OLD_KEY], $this->probedKeys);
    }

    public function testOldLiveKeyFromHistoryIsUsedWhileTheShopIsInTestMode(): void
    {
        $this->givenPayment(ApiKeyReferenceUtility::fromApiKey(self::OLD_LIVE_KEY));
        $this->apiKeyHistoryService->method('findForShop')->willReturn([self::OLD_LIVE_KEY]);
        $this->keysWithAccess = [self::OLD_LIVE_KEY];

        $client = $this->createProvider()->getForTransaction(self::TRANSACTION_ID);

        self::assertSame($this->clientFor(self::OLD_LIVE_KEY), $client);
        self::assertSame(Config::ENVIRONMENT_LIVE, $this->builtEnvironments[self::OLD_LIVE_KEY]);
    }

    public function testOrderFromBeforeTheUpdateFindsItsKeyInHistoryAndRemembersIt(): void
    {
        $this->givenPayment(null);
        $this->apiKeyHistoryService->method('findForShop')->willReturn([self::OLD_KEY]);
        $this->keysWithAccess = [self::OLD_KEY];

        $this->paymentMethodRepository->expects($this->once())
            ->method('updateApiKeyRef')
            ->with(self::TRANSACTION_ID, ApiKeyReferenceUtility::fromApiKey(self::OLD_KEY));

        $client = $this->createProvider()->getForTransaction(self::TRANSACTION_ID);

        self::assertSame($this->clientFor(self::OLD_KEY), $client);
        self::assertSame([self::CURRENT_KEY, self::OLD_KEY], $this->probedKeys);
    }

    public function testOrderFromBeforeTheUpdateReadableWithTheCurrentKeyRemembersTheCurrentKey(): void
    {
        $this->givenPayment(null);
        $this->apiKeyHistoryService->method('findForShop')->willReturn([self::OLD_KEY]);
        $this->keysWithAccess = [self::CURRENT_KEY, self::OLD_KEY];

        $this->paymentMethodRepository->expects($this->once())
            ->method('updateApiKeyRef')
            ->with(self::TRANSACTION_ID, ApiKeyReferenceUtility::fromApiKey(self::CURRENT_KEY));

        $client = $this->createProvider()->getForTransaction(self::TRANSACTION_ID);

        self::assertSame($this->clientFor(self::CURRENT_KEY), $client);
        self::assertSame([self::CURRENT_KEY], $this->probedKeys);
    }

    public function testWhenNoKeyCanReadTheTransactionTheCurrentKeyIsUsedAndNothingIsRemembered(): void
    {
        $this->givenPayment(null);
        $this->apiKeyHistoryService->method('findForShop')->willReturn([self::OLD_KEY]);
        $this->paymentMethodRepository->expects($this->never())->method('updateApiKeyRef');

        $client = $this->createProvider()->getForTransaction(self::TRANSACTION_ID);

        self::assertSame($this->clientFor(self::CURRENT_KEY), $client);
    }

    public function testShopWithoutHistoryUsesItsKeyWithoutAnApiCall(): void
    {
        $this->givenPayment(null);
        $this->apiKeyHistoryService->method('findForShop')->willReturn([]);

        $client = $this->createProvider()->getForTransaction(self::TRANSACTION_ID);

        self::assertSame($this->clientFor(self::CURRENT_KEY), $client);
        self::assertSame([], $this->probedKeys);
    }

    public function testShopKeyIsCheckedAgainstTheShopModeNotItsOwnPrefix(): void
    {
        $this->configuration = $this->createMock(ConfigurationAdapter::class);
        $this->configuration->method('get')->willReturnCallback(function ($key) {
            if (Config::MOLLIE_ENVIRONMENT === $key) {
                return (string) Config::ENVIRONMENT_LIVE;
            }

            return Config::MOLLIE_API_KEY === $key ? self::CURRENT_KEY : null;
        });

        $this->createProvider()->getForShop();

        self::assertSame(Config::ENVIRONMENT_LIVE, $this->builtEnvironments[self::CURRENT_KEY]);
    }

    public function testResolvedKeyIsTheOneThatCanReadTheTransaction(): void
    {
        $this->givenPayment(null);
        $this->apiKeyHistoryService->method('findForShop')->willReturn([self::OLD_KEY]);
        $this->keysWithAccess = [self::OLD_KEY];

        self::assertSame(self::OLD_KEY, $this->createProvider()->resolveApiKeyForTransaction(self::TRANSACTION_ID));
    }

    private function givenPayment(?string $apiKeyRef): void
    {
        $this->paymentMethodRepository->method('getPaymentBy')->willReturn([
            'transaction_id' => self::TRANSACTION_ID,
            'order_id' => 0,
            'cart_id' => 0,
            'api_key_ref' => $apiKeyRef,
        ]);
    }

    private function createProvider(): MollieApiClientProvider
    {
        $moduleFactory = $this->createMock(ModuleFactory::class);
        $moduleFactory->method('getModuleVersion')->willReturn('6.5.0');

        return new MollieApiClientProvider(
            $this->configuration,
            $this->apiKeyService,
            $moduleFactory,
            $this->paymentMethodRepository,
            $this->apiKeyHistoryService
        );
    }

    /**
     * @return MollieApiClient|MockObject
     */
    private function clientFor(string $apiKey)
    {
        if (isset($this->clients[$apiKey])) {
            return $this->clients[$apiKey];
        }

        $payments = $this->createMock(PaymentEndpoint::class);
        $payments->method('get')->willReturnCallback(function () use ($apiKey) {
            $this->probedKeys[] = $apiKey;

            if (!in_array($apiKey, $this->keysWithAccess, true)) {
                throw new ApiException('Not found', 404);
            }

            return null;
        });

        $client = $this->createMock(MollieApiClient::class);
        $client->payments = $payments;

        return $this->clients[$apiKey] = $client;
    }
}
