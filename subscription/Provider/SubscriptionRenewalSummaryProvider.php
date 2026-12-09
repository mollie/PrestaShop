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

namespace Mollie\Subscription\Provider;

use Mollie\Adapter\ConfigurationAdapter;
use Mollie\Config\Config;
use Mollie\Subscription\DTO\SubscriptionOrderAmountProviderData;
use Mollie\Subscription\DTO\SubscriptionRenewalSummary;
use Mollie\Subscription\Exception\CouldNotProvideSubscriptionRenewalSummary;
use Mollie\Subscription\Repository\CombinationRepository;
use Mollie\Subscription\Validator\SubscriptionOrderValidator;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * What the customer agrees to before paying for a subscription. Built with the same providers
 * that create the subscription after the first payment, so the amount shown is the amount charged.
 */
class SubscriptionRenewalSummaryProvider
{
    /** @var ConfigurationAdapter */
    private $configuration;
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

    public function __construct(
        ConfigurationAdapter $configuration,
        SubscriptionOrderValidator $subscriptionOrderValidator,
        SubscriptionProductProvider $subscriptionProductProvider,
        SubscriptionOrderAmountProvider $subscriptionOrderAmountProvider,
        SubscriptionIntervalProvider $subscriptionIntervalProvider,
        SubscriptionStartDateProvider $subscriptionStartDateProvider,
        CombinationRepository $combinationRepository
    ) {
        $this->configuration = $configuration;
        $this->subscriptionOrderValidator = $subscriptionOrderValidator;
        $this->subscriptionProductProvider = $subscriptionProductProvider;
        $this->subscriptionOrderAmountProvider = $subscriptionOrderAmountProvider;
        $this->subscriptionIntervalProvider = $subscriptionIntervalProvider;
        $this->subscriptionStartDateProvider = $subscriptionStartDateProvider;
        $this->combinationRepository = $combinationRepository;
    }

    /**
     * Returns null when the cart does not start a subscription, or has no delivery address yet
     * (a one page checkout shows the payment block before the address is chosen).
     *
     * @throws CouldNotProvideSubscriptionRenewalSummary when the renewal cannot be priced, e.g. the
     *                                                   subscription carrier does not deliver to the address
     */
    public function get(\Cart $cart): ?SubscriptionRenewalSummary
    {
        if (!(int) $cart->id_address_delivery || !$this->subscriptionOrderValidator->validate($cart)) {
            return null;
        }

        try {
            $subscriptionProduct = $this->subscriptionProductProvider->getProduct($cart->getProducts());
            $productAttributeId = (int) $subscriptionProduct['id_product_attribute'];

            $amount = $this->subscriptionOrderAmountProvider->get(
                SubscriptionOrderAmountProviderData::create(
                    (int) $cart->id_address_delivery,
                    (int) $cart->id,
                    (int) $cart->id_customer,
                    $subscriptionProduct,
                    (int) $this->configuration->get(Config::MOLLIE_SUBSCRIPTION_ORDER_CARRIER_ID),
                    (int) $cart->id_currency,
                    (float) $subscriptionProduct['total_wt']
                )
            );

            $interval = $this->subscriptionIntervalProvider->getSubscriptionInterval($productAttributeId);
            $startDate = $this->subscriptionStartDateProvider->getSubscriptionStartDate(
                $this->combinationRepository->getById($productAttributeId)
            );
        } catch (\Throwable $exception) {
            throw CouldNotProvideSubscriptionRenewalSummary::failedToProvideRenewalSummary($exception, (int) $cart->id);
        }

        $amountData = $amount->toArray();

        return new SubscriptionRenewalSummary(
            (float) $amountData['value'],
            (string) $amountData['currency'],
            $interval->jsonSerialize(),
            (string) $startDate
        );
    }

    /**
     * False when the cart starts a subscription that could not be created after payment.
     */
    public function isRenewable(\Cart $cart): bool
    {
        try {
            $this->get($cart);
        } catch (CouldNotProvideSubscriptionRenewalSummary $exception) {
            return false;
        }

        return true;
    }
}
