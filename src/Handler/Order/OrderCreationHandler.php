<?php
/**
 * Copyright (c) 2012-2020, Mollie B.V.
 * All rights reserved.
 *
 * Redistribution and use in source and binary forms, with or without
 * modification, are permitted provided that the following conditions are met:
 *
 * - Redistributions of source code must retain the above copyright notice,
 *    this list of conditions and the following disclaimer.
 * - Redistributions in binary form must reproduce the above copyright
 *    notice, this list of conditions and the following disclaimer in the
 *    documentation and/or other materials provided with the distribution.
 *
 * THIS SOFTWARE IS PROVIDED BY THE AUTHOR AND CONTRIBUTORS ``AS IS'' AND ANY
 * EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE IMPLIED
 * WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE
 * DISCLAIMED. IN NO EVENT SHALL THE AUTHOR OR CONTRIBUTORS BE LIABLE FOR ANY
 * DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL DAMAGES
 * (INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR
 * SERVICES; LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER
 * CAUSED AND ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT
 * LIABILITY, OR TORT (INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY
 * OUT OF THE USE OF THIS SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH
 * DAMAGE.
 *
 * @author     Mollie B.V. <info@mollie.nl>
 * @copyright  Mollie B.V.
 * @license    Berkeley Software Distribution License (BSD-License 2) http://www.opensource.org/licenses/bsd-license.php
 *
 * @category   Mollie
 *
 * @see       https://www.mollie.nl
 * @codingStandardsIgnoreStart
 */

namespace Mollie\Handler\Order;

use Cart;
use Configuration;
use Currency;
use Mollie;
use Mollie\Api\Exceptions\ApiException;
use Mollie\Api\Resources\Order as MollieOrderAlias;
use Mollie\Api\Resources\Payment as MolliePaymentAlias;
use Mollie\Api\Types\PaymentStatus;
use Mollie\Config\Config;
use Mollie\DTO\OrderData;
use Mollie\DTO\OrderLine;
use Mollie\DTO\PaymentData;
use Mollie\DTO\PaymentFeeData;
use Mollie\Exception\FailedToProvidePaymentFeeException;
use Mollie\Exception\OrderCreationException;
use Mollie\Factory\ModuleFactory;
use Mollie\Logger\PrestaLoggerInterface;
use Mollie\Provider\PaymentFeeProviderInterface;
use Mollie\Repository\OrderRepositoryInterface;
use Mollie\Repository\PaymentMethodRepositoryInterface;
use Mollie\Service\ExpressComponent\ExpressCartCarrierService;
use Mollie\Service\ExpressComponent\ExpressCustomerDetailsService;
use Mollie\Service\MollieOrderCreationService;
use Mollie\Service\MollieOrderNumberService;
use Mollie\Service\OrderStatusService;
use Mollie\Service\PaymentFeeTextService;
use Mollie\Service\PaymentMethodService;
use Mollie\Subscription\Handler\SubscriptionCreationHandler;
use Mollie\Subscription\Validator\SubscriptionOrderValidator;
use Mollie\Utility\ExceptionUtility;
use Mollie\Utility\ExpressPaymentUtility;
use Mollie\Utility\TextGeneratorUtility;
use Mollie\Validator\PaymentAmountValidator;
use MolPaymentMethod;
use Order;
use PrestaShop\Decimal\Number;

if (!defined('_PS_VERSION_')) {
    exit;
}

// TODO: refactor
class OrderCreationHandler
{
    const FILE_NAME = 'OrderCreationHandler';
    /**
     * @var Mollie
     */
    private $module;
    /**
     * @var PaymentMethodRepositoryInterface
     */
    private $paymentMethodRepository;
    /**
     * @var PaymentMethodService
     */
    private $paymentMethodService;
    /** @var OrderPaymentFeeHandler */
    private $orderPaymentFeeHandler;
    /** @var OrderStatusService */
    private $orderStatusService;
    /** @var SubscriptionCreationHandler */
    private $recurringOrderCreation;
    /** @var SubscriptionOrderValidator */
    private $subscriptionOrder;
    /** @var PaymentFeeProviderInterface */
    private $paymentFeeProvider;
    /** @var PrestaLoggerInterface */
    private $logger;
    /** @var OrderRepositoryInterface */
    private $orderRepository;
    /** @var MollieOrderCreationService */
    private $mollieOrderCreationService;
    /** @var PaymentAmountValidator */
    private $paymentAmountValidator;
    /** @var MollieOrderNumberService */
    private $mollieOrderNumberService;
    /** @var ExpressCartCarrierService */
    private $expressCartCarrierService;

    public function __construct(
        ModuleFactory $module,
        PaymentMethodRepositoryInterface $paymentMethodRepository,
        PaymentMethodService $paymentMethodService,
        OrderPaymentFeeHandler $orderPaymentFeeHandler,
        OrderStatusService $orderStatusService,
        SubscriptionCreationHandler $recurringOrderCreation,
        SubscriptionOrderValidator $subscriptionOrder,
        PaymentFeeProviderInterface $paymentFeeProvider,
        PrestaLoggerInterface $logger,
        OrderRepositoryInterface $orderRepository,
        MollieOrderCreationService $mollieOrderCreationService,
        PaymentAmountValidator $paymentAmountValidator,
        MollieOrderNumberService $mollieOrderNumberService,
        ExpressCartCarrierService $expressCartCarrierService
    ) {
        $this->module = $module->getModule();
        $this->paymentMethodRepository = $paymentMethodRepository;
        $this->paymentMethodService = $paymentMethodService;
        $this->orderPaymentFeeHandler = $orderPaymentFeeHandler;
        $this->orderStatusService = $orderStatusService;
        $this->recurringOrderCreation = $recurringOrderCreation;
        $this->subscriptionOrder = $subscriptionOrder;
        $this->paymentFeeProvider = $paymentFeeProvider;
        $this->logger = $logger;
        $this->orderRepository = $orderRepository;
        $this->mollieOrderCreationService = $mollieOrderCreationService;
        $this->paymentAmountValidator = $paymentAmountValidator;
        $this->mollieOrderNumberService = $mollieOrderNumberService;
        $this->expressCartCarrierService = $expressCartCarrierService;
    }

    /**
     * @param MollieOrderAlias|MolliePaymentAlias $apiPayment
     *
     * @throws FailedToProvidePaymentFeeException
     * @throws ApiException
     * @throws OrderCreationException
     * @throws \PrestaShopDatabaseException
     * @throws \PrestaShopException
     */
    public function createOrder($apiPayment, int $cartId, bool $isAuthorizablePayment = false): int
    {
        if ($isAuthorizablePayment) {
            $orderStatus = (int) \Configuration::get(Config::MOLLIE_AUTHORIZABLE_PAYMENT_STATUS_AUTHORIZED)
                ?: (int) Config::getStatuses()[PaymentStatus::STATUS_AUTHORIZED];
        } else {
            $orderStatus = (int) Config::getStatuses()[PaymentStatus::STATUS_PAID];
        }

        $cart = new Cart($cartId);

        $isExpressPayment = ExpressPaymentUtility::isExpressPayment($apiPayment);
        $isCollectPayment = $isExpressPayment && ExpressPaymentUtility::isCollectPayment($apiPayment);

        /** @var ExpressCustomerDetailsService|null $expressCustomerDetailsService */
        $expressCustomerDetailsService = $isCollectPayment ? $this->module->getService(ExpressCustomerDetailsService::class) : null;

        // Mollie's sheet collected the customer, the addresses and the shipping option.
        if ($expressCustomerDetailsService) {
            $expressCustomerDetailsService->applyToCart($cart, $apiPayment);
        }

        // A one page checkout save can land between the session and this webhook and leave the
        // shopper's carrier choice under its temporary address again.
        if ($isExpressPayment) {
            $this->expressCartCarrierService->restoreCarrierChoice($cart);
        }

        $originalAmount = $cart->getOrderTotal(
            true,
            Cart::BOTH
        );

        $paymentMethod = $this->paymentMethodService->getPaymentMethod($apiPayment);

        // The Express Component picks the method inside Mollie's sheet, so no per-method fee was
        // quoted to the shopper and none may be charged, even when the matching method row has one.
        $paymentFeeData = $isExpressPayment
            ? new PaymentFeeData(0.00, 0.00, 0.00, false)
            : $this->paymentFeeProvider->getPaymentFee($paymentMethod, (float) $originalAmount, $cart);

        $existingOrderId = (int) Order::getIdByCartId((int) $cartId);
        if ($existingOrderId) {
            $this->logger->error(sprintf('%s - Order already exists for cart, skipping creation', self::FILE_NAME), [
                'transaction_id' => $apiPayment->id,
                'cart_id' => $cartId,
                'existing_order_id' => $existingOrderId,
                'mollie_status' => $apiPayment->status,
            ]);

            return 0;
        }

        $paymentMethodName = $this->paymentMethodService->getPaymentMethodName($paymentMethod, $apiPayment);

        $currency = new Currency($cart->id_currency);

        if (!$this->paymentAmountValidator->validate((float) $originalAmount, (string) $currency->iso_code, $paymentFeeData, $apiPayment)) {
            $orderId = $this->createPaymentErrorOrder($apiPayment, $cart, $paymentMethodName, (float) $originalAmount, $paymentFeeData);

            if ($expressCustomerDetailsService) {
                $expressCustomerDetailsService->hideOrderAddresses(new Order($orderId));
            }

            return $orderId;
        }

        if (!$paymentFeeData->isActive()) {
            // Paid orders are created in the "awaiting" state and then moved to paid through the
            // status service, so a stock-0 backorder is transformed to "On backorder (paid)".
            // Authorizable payments keep their integer status: an authorized (uncaptured) order
            // must not be turned into a paid status.
            $this->module->validateOrder(
                (int) $cartId,
                $isAuthorizablePayment ? $orderStatus : (int) Configuration::get(Config::MOLLIE_STATUS_AWAITING),
                (float) $apiPayment->amount->value,
                $paymentMethodName,
                null,
                ['transaction_id' => $apiPayment->id],
                null,
                false,
                $cart->secure_key
            );

            $orderId = $this->orderRepository->getOrderIdByCartId((int) $cartId);

            if (!$isAuthorizablePayment) {
                $this->orderStatusService->setOrderStatus($orderId, PaymentStatus::STATUS_PAID);
            }

            if ($expressCustomerDetailsService) {
                $expressCustomerDetailsService->hideOrderAddresses(new Order($orderId));
            }

            $this->createRecurringOrderEntity(new Order($orderId), $paymentMethod->id_method ?: $apiPayment->method);

            return $orderId;
        }

        /** @var PaymentFeeTextService $paymentFeeTextService */
        $paymentFeeTextService = $this->module->getService(PaymentFeeTextService::class);

        $paymentMethodName = $paymentFeeTextService->formatPaymentMethodNameWithFee(
            $paymentMethodName,
            $paymentFeeData->getPaymentFeeTaxIncl(),
            new \Currency($cart->id_currency)
        );

        $this->module->validateOrder(
            (int) $cartId,
            (int) Configuration::get(Mollie\Config\Config::MOLLIE_STATUS_AWAITING),
            (float) $apiPayment->amount->value,
            $paymentMethodName,
            null,
            ['transaction_id' => $apiPayment->id],
            null,
            false,
            $cart->secure_key
        );

        $orderId = $this->orderRepository->getOrderIdByCartId((int) $cartId);

        $this->orderPaymentFeeHandler->addOrderPaymentFee($orderId, $apiPayment);

        // Same backorder-aware transition as the no-fee branch: pass the paid status as a string so
        // the status service can move a stock-0 backorder to "On backorder (paid)".
        $this->orderStatusService->setOrderStatus(
            $orderId,
            $isAuthorizablePayment ? $orderStatus : PaymentStatus::STATUS_PAID
        );

        $this->createRecurringOrderEntity(new Order($orderId), $paymentMethod->id_method ?: $apiPayment->method);

        return $orderId;
    }

    /**
     * @param MollieOrderAlias|MolliePaymentAlias $apiPayment
     */
    private function createPaymentErrorOrder($apiPayment, Cart $cart, string $paymentMethodName, float $cartTotal, PaymentFeeData $paymentFeeData): int
    {
        $this->logger->error(sprintf('%s - Wrong cart amount while creating order', self::FILE_NAME), [
            'transaction_id' => $apiPayment->id,
            'cart_id' => $cart->id,
            'cart_amount' => $cartTotal,
            'payment_fee' => $paymentFeeData->isActive() ? $paymentFeeData->getPaymentFeeTaxIncl() : 0,
            'api_payment_amount' => $apiPayment->amount->value,
            'api_payment_currency' => $apiPayment->amount->currency,
        ]);

        $this->paymentMethodRepository->updatePaymentReason($apiPayment->id, Config::WRONG_AMOUNT_REASON);

        $this->module->validateOrder(
            (int) $cart->id,
            (int) Configuration::get('PS_OS_ERROR'),
            (float) $apiPayment->amount->value,
            $paymentMethodName,
            null,
            ['transaction_id' => $apiPayment->id],
            null,
            false,
            $cart->secure_key
        );

        $orderId = $this->orderRepository->getOrderIdByCartId((int) $cart->id);

        $order = new Order($orderId);
        $order->addOrderPayment((float) $apiPayment->amount->value, $paymentMethodName, $apiPayment->id);

        return $orderId;
    }

    /**
     * @param PaymentData|OrderData $paymentData
     *
     * @return OrderData|PaymentData
     */
    public function createBankTransferOrder($paymentData, Cart $cart)
    {
        /** @var PaymentMethodRepositoryInterface $paymentMethodRepository */
        $paymentMethodRepository = $this->module->getService(PaymentMethodRepositoryInterface::class);

        $environment = (int) Configuration::get(Config::MOLLIE_ENVIRONMENT);
        $paymentMethodId = $this->paymentMethodRepository->getPaymentMethodIdByMethodId($paymentData->getMethod(), $environment);
        $paymentMethodObj = new MolPaymentMethod((int) $paymentMethodId);

        $paymentMethodName = $paymentMethodObj->method_name
            ?: (Config::$methods[$paymentData->getMethod()] ?? $this->module->name);

        $paymentFeeData = $this->paymentFeeProvider->getPaymentFee($paymentMethodObj, $cart->getOrderTotal(), $cart);

        /** @var PaymentFeeTextService $paymentFeeTextService */
        $paymentFeeTextService = $this->module->getService(PaymentFeeTextService::class);

        $paymentMethodName = $paymentFeeTextService->formatPaymentMethodNameWithFee(
            $paymentMethodName,
            $paymentFeeData->getPaymentFeeTaxIncl(),
            new Currency($cart->id_currency)
        );

        $this->module->validateOrder(
            (int) $cart->id,
            (int) Configuration::get(Config::MOLLIE_STATUS_OPEN),
            (float) $paymentData->getAmount()->getValue(),
            $paymentMethodName,
            null,
            [],
            null,
            false,
            $cart->secure_key
        );

        $orderId = $this->orderRepository->getOrderIdByCartId((int) $cart->id);
        $order = new Order($orderId);

        $environment = (int) Configuration::get(Mollie\Config\Config::MOLLIE_ENVIRONMENT);
        $paymentMethodId = $this->paymentMethodRepository->getPaymentMethodIdByMethodId($paymentData->getMethod(), $environment);
        $paymentMethodObj = new MolPaymentMethod((int) $paymentMethodId);
        $orderNumber = TextGeneratorUtility::generateDescriptionFromCart($paymentMethodObj->description, $order->id);

        if ($paymentData instanceof PaymentData) {
            $paymentData->setDescription($orderNumber);
        } elseif ($paymentData instanceof OrderData) {
            $paymentData->setOrderNumber($orderNumber);
        }

        $originalAmount = $cart->getOrderTotal(
            true,
            Cart::BOTH
        );
        $paymentFee = 0;

        if ($paymentData instanceof PaymentData) {
            $environment = (int) Configuration::get(Config::MOLLIE_ENVIRONMENT);
            $paymentMethod = new MolPaymentMethod(
                $paymentMethodRepository->getPaymentMethodIdByMethodId($paymentData->getMethod(), $environment)
            );

            $paymentFeeData = $this->paymentFeeProvider->getPaymentFee($paymentMethod, (float) $originalAmount, $cart);

            $paymentFee = $paymentFeeData->getPaymentFeeTaxIncl();
        } else {
            /** @var OrderLine $line */
            foreach ($paymentData->getLines() as $line) {
                if ($line->getSku() === Config::PAYMENT_FEE_SKU) {
                    $paymentFee = $line->getUnitPrice()->getValue();
                }
            }
        }

        if (!$paymentFee) {
            return $paymentData;
        }

        $order->total_paid_tax_excl = (float) (new Number((string) $order->total_paid_tax_excl))->plus((new Number((string) $paymentFee)))->toPrecision(2);
        $order->total_paid_tax_incl = (float) (new Number((string) $order->total_paid_tax_incl))->plus((new Number((string) $paymentFee)))->toPrecision(2);
        $order->total_paid = (float) $paymentData->getAmount()->getValue();
        $order->total_paid_real = (float) $paymentData->getAmount()->getValue();
        $order->update();

        return $paymentData;
    }

    /**
     * @param MollieOrderAlias|MolliePaymentAlias $apiPayment
     */
    public function createPendingOrder($apiPayment, int $cartId): int
    {
        $orderId = (int) Order::getIdByCartId($cartId);
        if ($orderId) {
            return $orderId;
        }

        $paymentMethod = $this->paymentMethodService->getPaymentMethod($apiPayment);
        $cart = new Cart($cartId);

        $this->module->validateOrder(
            $cartId,
            (int) Configuration::get(Config::MOLLIE_STATUS_AWAITING),
            (float) $apiPayment->amount->value,
            $this->paymentMethodService->getPaymentMethodName($paymentMethod, $apiPayment),
            null,
            ['transaction_id' => $apiPayment->id],
            null,
            false,
            $cart->secure_key
        );

        $orderId = $this->orderRepository->getOrderIdByCartId($cartId);
        if (!$orderId) {
            return 0;
        }

        $order = new Order($orderId);
        $environment = (int) Configuration::get(Config::MOLLIE_ENVIRONMENT);
        $paymentMethodId = $this->paymentMethodRepository->getPaymentMethodIdByMethodId($apiPayment->method, $environment);
        $paymentMethodObj = new MolPaymentMethod((int) $paymentMethodId);

        if ($apiPayment->resource === Config::MOLLIE_API_STATUS_PAYMENT) {
            $apiPayment->description = TextGeneratorUtility::generateDescriptionFromCart($paymentMethodObj->description, $orderId);
            $apiPayment->update();
        } else {
            $orderNumber = TextGeneratorUtility::generateDescriptionFromCart($paymentMethodObj->description, $orderId);
            $this->mollieOrderNumberService->assign($this->module->getApiClient(), $apiPayment, $orderNumber);
        }

        $this->paymentMethodRepository->savePaymentStatus(
            $apiPayment->id,
            $apiPayment->status,
            $orderId,
            $apiPayment->method
        );
        $this->mollieOrderCreationService->updateMolliePaymentReference($apiPayment->id, $order->reference);

        return $orderId;
    }

    private function createRecurringOrderEntity(Order $order, string $method): void
    {
        $cart = new Cart($order->id_cart);

        if (!$this->subscriptionOrder->validate($cart)) {
            return;
        }

        try {
            $this->recurringOrderCreation->handle($order, $method);
        } catch (\Throwable $exception) {
            $this->logger->error(sprintf('%s - Failed to create recurring order', self::FILE_NAME), [
                    'exceptions' => ExceptionUtility::getExceptions($exception),
                ]
            );
        }
    }
}
