<?php

namespace Mollie\Tests\Unit\Subscription\Provider;

use Mollie\Subscription\DTO\Object\Amount;
use Mollie\Subscription\DTO\Object\Interval;
use Mollie\Subscription\DTO\SubscriptionOrderAmountProviderData;
use Mollie\Subscription\Exception\CouldNotProvideSubscriptionCarrierDeliveryPrice;
use Mollie\Subscription\Exception\CouldNotProvideSubscriptionOrderAmount;
use Mollie\Subscription\Exception\CouldNotProvideSubscriptionRenewalSummary;
use Mollie\Subscription\Exception\ExceptionCode;
use Mollie\Subscription\Provider\SubscriptionIntervalProvider;
use Mollie\Subscription\Provider\SubscriptionOrderAmountProvider;
use Mollie\Subscription\Provider\SubscriptionProductProvider;
use Mollie\Subscription\Provider\SubscriptionRenewalSummaryProvider;
use Mollie\Subscription\Provider\SubscriptionStartDateProvider;
use Mollie\Subscription\Repository\CombinationRepository;
use Mollie\Subscription\Validator\SubscriptionOrderValidator;
use Mollie\Tests\Unit\BaseTestCase;

class SubscriptionRenewalSummaryProviderTest extends BaseTestCase
{
    private const SUBSCRIPTION_CARRIER_ID = 2;

    /** @var SubscriptionOrderValidator */
    private $subscriptionOrderValidator;
    /** @var SubscriptionProductProvider */
    private $subscriptionProductProvider;
    /** @var SubscriptionOrderAmountProvider */
    private $subscriptionOrderAmountProvider;
    /** @var SubscriptionIntervalProvider */
    private $subscriptionIntervalProvider;
    /** @var SubscriptionStartDateProvider */
    private $subscriptionStartDateProvider;
    /** @var CombinationRepository */
    private $combinationRepository;

    public function setUp(): void
    {
        parent::setUp();

        $this->subscriptionOrderValidator = $this->mock(SubscriptionOrderValidator::class);
        $this->subscriptionProductProvider = $this->mock(SubscriptionProductProvider::class);
        $this->subscriptionOrderAmountProvider = $this->mock(SubscriptionOrderAmountProvider::class);
        $this->subscriptionIntervalProvider = $this->mock(SubscriptionIntervalProvider::class);
        $this->subscriptionStartDateProvider = $this->mock(SubscriptionStartDateProvider::class);
        $this->combinationRepository = $this->mock(CombinationRepository::class);

        $this->configuration->method('get')->willReturn((string) self::SUBSCRIPTION_CARRIER_ID);

        $this->cart->id = 6;
        $this->cart->id_address_delivery = 7;
        $this->cart->id_customer = 2;
        $this->cart->id_currency = 1;
    }

    public function testItReturnsNullWhenCartHasNoSubscriptionProduct(): void
    {
        $this->subscriptionOrderValidator->method('validate')->willReturn(false);
        $this->subscriptionOrderAmountProvider->expects($this->never())->method('get');

        $provider = $this->createProvider();

        $this->assertNull($provider->get($this->cart));
        $this->assertTrue($provider->isRenewable($this->cart));
    }

    public function testItReturnsNullBeforeTheCustomerChoseADeliveryAddress(): void
    {
        $this->cart->id_address_delivery = 0;
        $this->subscriptionOrderValidator->method('validate')->willReturn(true);
        $this->subscriptionOrderAmountProvider->expects($this->never())->method('get');

        $provider = $this->createProvider();

        $this->assertNull($provider->get($this->cart));
        $this->assertTrue($provider->isRenewable($this->cart));
    }

    public function testItProvidesTheAmountFrequencyAndStartDateOfTheRenewal(): void
    {
        $product = ['id_product' => 6, 'id_product_attribute' => 41, 'total_wt' => 14.28];

        $this->subscriptionOrderValidator->method('validate')->willReturn(true);
        $this->cart->method('getProducts')->willReturn([$product]);
        $this->subscriptionProductProvider->method('getProduct')->willReturn($product);

        $this->subscriptionOrderAmountProvider
            ->expects($this->once())
            ->method('get')
            ->with(SubscriptionOrderAmountProviderData::create(7, 6, 2, $product, self::SUBSCRIPTION_CARRIER_ID, 1, 14.28))
            ->willReturn(new Amount(22.68, 'EUR'));

        $this->subscriptionIntervalProvider->method('getSubscriptionInterval')->with(41)->willReturn(new Interval(1, 'month'));
        $combination = $this->mock(\Combination::class);
        $this->combinationRepository->method('getById')->with(41)->willReturn($combination);
        $this->subscriptionStartDateProvider->method('getSubscriptionStartDate')->with($combination)->willReturn('2027-01-09');

        $summary = $this->createProvider()->get($this->cart);

        $this->assertSame(22.68, $summary->getAmount());
        $this->assertSame('1 month', $summary->getInterval());
        $this->assertSame('2027-01-09', $summary->getStartDate());
    }

    public function testItFailsWhenTheSubscriptionCarrierCannotDeliverToTheAddress(): void
    {
        $this->mockSubscriptionCart();
        $this->subscriptionOrderAmountProvider
            ->method('get')
            ->willThrowException(CouldNotProvideSubscriptionOrderAmount::failedToProvideCarrierDeliveryPrice(
                CouldNotProvideSubscriptionCarrierDeliveryPrice::failedToApplySelectedCarrier(2)
            ));

        $provider = $this->createProvider();

        $this->assertFalse($provider->isRenewable($this->cart));

        $this->expectException(CouldNotProvideSubscriptionRenewalSummary::class);
        $this->expectExceptionCode(ExceptionCode::CART_SUBSCRIPTION_CARRIER_CANNOT_DELIVER);

        $provider->get($this->cart);
    }

    public function testItFailsWithoutBlamingTheAddressWhenTheSubscriptionSetupIsBroken(): void
    {
        $this->mockSubscriptionCart();
        $this->subscriptionOrderAmountProvider
            ->method('get')
            ->willThrowException(CouldNotProvideSubscriptionOrderAmount::failedToProvideCarrierDeliveryPrice(
                CouldNotProvideSubscriptionCarrierDeliveryPrice::failedToGetSelectedCarrierPrice(2)
            ));

        $provider = $this->createProvider();

        $this->assertFalse($provider->isRenewable($this->cart));

        $this->expectException(CouldNotProvideSubscriptionRenewalSummary::class);
        $this->expectExceptionCode(ExceptionCode::CART_FAILED_TO_PROVIDE_RENEWAL_SUMMARY);

        $provider->get($this->cart);
    }

    public function testItPricesTheRenewalOncePerCartState(): void
    {
        $this->mockSubscriptionCart();
        $this->subscriptionOrderAmountProvider
            ->expects($this->once())
            ->method('get')
            ->willThrowException(CouldNotProvideSubscriptionOrderAmount::failedToProvideCarrierDeliveryPrice(
                CouldNotProvideSubscriptionCarrierDeliveryPrice::failedToApplySelectedCarrier(2)
            ));

        $provider = $this->createProvider();

        $this->assertFalse($provider->isRenewable($this->cart));
        $this->assertFalse($provider->isRenewable($this->cart));
    }

    private function mockSubscriptionCart(): void
    {
        $product = ['id_product' => 6, 'id_product_attribute' => 41, 'total_wt' => 14.28];

        $this->subscriptionOrderValidator->method('validate')->willReturn(true);
        $this->cart->method('getProducts')->willReturn([$product]);
        $this->subscriptionProductProvider->method('getProduct')->willReturn($product);
    }

    private function createProvider(): SubscriptionRenewalSummaryProvider
    {
        return new SubscriptionRenewalSummaryProvider(
            $this->configuration,
            $this->subscriptionOrderValidator,
            $this->subscriptionProductProvider,
            $this->subscriptionOrderAmountProvider,
            $this->subscriptionIntervalProvider,
            $this->subscriptionStartDateProvider,
            $this->combinationRepository
        );
    }
}
