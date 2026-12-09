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
use Mollie\Subscription\Exception\CouldNotProvideSubscriptionCarrierDeliveryPrice;
use Mollie\Subscription\Exception\CouldNotProvideSubscriptionRenewalSummary;
use Mollie\Subscription\Exception\ExceptionCode;
use Mollie\Subscription\Repository\CombinationRepository;
use Mollie\Subscription\Validator\SubscriptionOrderValidator;

if (!defined('_PS_VERSION_')) {
    exit;
}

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
    /** @var array<string, SubscriptionRenewalSummary|CouldNotProvideSubscriptionRenewalSummary|null> */
    private $results = [];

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
     * @throws CouldNotProvideSubscriptionRenewalSummary
     */
    public function get(\Cart $cart): ?SubscriptionRenewalSummary
    {
        $key = sprintf('%d-%d-%s', (int) $cart->id, (int) $cart->id_address_delivery, (string) $cart->date_upd);

        if (!array_key_exists($key, $this->results)) {
            try {
                $this->results[$key] = $this->build($cart);
            } catch (CouldNotProvideSubscriptionRenewalSummary $exception) {
                $this->results[$key] = $exception;
            }
        }

        if ($this->results[$key] instanceof CouldNotProvideSubscriptionRenewalSummary) {
            throw $this->results[$key];
        }

        return $this->results[$key];
    }

    public function isRenewable(\Cart $cart): bool
    {
        try {
            $this->get($cart);
        } catch (CouldNotProvideSubscriptionRenewalSummary $exception) {
            return false;
        }

        return true;
    }

    /**
     * @throws CouldNotProvideSubscriptionRenewalSummary
     */
    private function build(\Cart $cart): ?SubscriptionRenewalSummary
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
            if ($this->isCarrierDeliveryFailure($exception)) {
                throw CouldNotProvideSubscriptionRenewalSummary::subscriptionCarrierCannotDeliver($exception, (int) $cart->id);
            }

            throw CouldNotProvideSubscriptionRenewalSummary::failedToProvideRenewalSummary($exception, (int) $cart->id);
        }

        $amountData = $amount->toArray();

        return new SubscriptionRenewalSummary(
            (float) $amountData['value'],
            $interval->jsonSerialize(),
            (string) $startDate
        );
    }

    private function isCarrierDeliveryFailure(\Throwable $exception): bool
    {
        for ($current = $exception; $current; $current = $current->getPrevious()) {
            if ($current instanceof CouldNotProvideSubscriptionCarrierDeliveryPrice
                && $current->getCode() === ExceptionCode::ORDER_FAILED_TO_APPLY_SELECTED_CARRIER
            ) {
                return true;
            }
        }

        return false;
    }
}
