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

use Mollie\Adapter\Context;
use Mollie\Builder\ApiTestFeedbackBuilder;
use Mollie\Provider\CreditCardLogoProvider;
use Mollie\Provider\TaxCalculatorProvider;
use Mollie\Repository\PaymentMethodRepository;
use Mollie\Repository\PaymentMethodRepositoryInterface;
use Mollie\Service\ApiService;
use Mollie\Service\CancelService;
use Mollie\Service\CaptureService;
use Mollie\Service\MolliePaymentMailService;
use Mollie\Service\OrderTransactionGuard;
use Mollie\Service\RefundService;
use Mollie\Service\ShipmentServiceInterface;
use Mollie\Service\ShipService;
use Mollie\Utility\NumberUtility;
use Mollie\Utility\TransactionUtility;
use Mollie\Verification\Employee\CanEditOrders;
use Mollie\Verification\Employee\DeniesAjaxWithoutTabRight;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminMollieAjaxController extends ModuleAdminController
{
    use DeniesAjaxWithoutTabRight;

    private const ACTION_RIGHTS = [
        'togglePaymentMethod' => ['edit', 'AdminMolliePaymentMethods'],
        'validateLogo' => ['edit', 'AdminMolliePaymentMethods'],
        'updateFixedPaymentFeePrice' => ['view', 'AdminMolliePaymentMethods'],
        'testApiKeys' => ['view', 'AdminMollieAuthentication'],
        'resendPaymentMail' => ['edit', 'AdminOrders'],
        'retrieve' => ['view', 'AdminOrders'],
        'getShipmentInfo' => ['view', 'AdminOrders'],
    ];

    /** @var Mollie */
    public $module;

    public function postProcess()
    {
        if (!Tools::isSubmit('ajax')) {
            return;
        }

        $action = Tools::getValue('action');

        $this->context->smarty->assign('bootstrap', true);

        if (is_string($action) && $this->denyWithoutActionRight($action)) {
            return;
        }

        switch ($action) {
            case 'togglePaymentMethod':
                $this->togglePaymentMethod();
                break;
            case 'resendPaymentMail':
                $this->resendPaymentMail();
                break;
            case 'testApiKeys':
                $this->testApiKeys();
                break;
            case 'validateLogo':
                $this->validateLogo();
                break;
            case 'updateFixedPaymentFeePrice':
                $this->updateFixedPaymentFeePrice();
                break;
            case 'refundAll':
            case 'refund':
                $this->processRefund();
                break;
            case 'shipAll':
            case 'ship':
                $this->processShip();
                break;
            case 'captureAll':
            case 'capture':
                $this->processCapture();
                break;
            case 'cancelAll':
            case 'cancel':
                $this->processCancel();
                break;
            case 'retrieve':
                $this->retrieveOrderInfo();
                break;
            case 'getShipmentInfo':
                $this->getShipmentInfo();
                break;
            default:
                break;
        }
    }

    private function denyWithoutActionRight(string $action): bool
    {
        if (!isset(self::ACTION_RIGHTS[$action])) {
            return false;
        }

        list($right, $tab) = self::ACTION_RIGHTS[$action];

        return $this->denyAjaxWithoutTabRight($right, $tab);
    }

    /**
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    private function togglePaymentMethod()
    {
        $paymentMethod = Tools::getValue('paymentMethod');
        $paymentStatus = Tools::getValue('status');

        /** @var PaymentMethodRepository $paymentMethodRepo */
        $paymentMethodRepo = $this->module->getService(PaymentMethodRepository::class);
        $environment = (int) Configuration::get(Mollie\Config\Config::MOLLIE_ENVIRONMENT);
        $methodId = $paymentMethodRepo->getPaymentMethodIdByMethodId($paymentMethod, $environment);
        $method = new MolPaymentMethod($methodId);
        switch ($paymentStatus) {
            case 'deactivate':
                $method->enabled = false;
                break;
            case 'activate':
                $method->enabled = true;
                break;
        }
        $method->update();

        $this->ajaxRender(json_encode(
            [
                'success' => true,
                'paymentStatus' => (int) $method->enabled,
            ]
        ));
    }

    /**
     * @throws PrestaShopException
     */
    private function resendPaymentMail()
    {
        $orderId = Tools::getValue('id_order');

        /** @var MolliePaymentMailService $molliePaymentMailService */
        $molliePaymentMailService = $this->module->getService(MolliePaymentMailService::class);

        $response = $molliePaymentMailService->sendSecondChanceMail($orderId);

        $this->ajaxRender(json_encode($response));
    }

    /**
     * @throws PrestaShopException
     * @throws SmartyException
     */
    private function testApiKeys()
    {
        $testKey = Tools::getValue('testKey');
        $liveKey = Tools::getValue('liveKey');

        /** @var ApiTestFeedbackBuilder $apiTestFeedbackBuilder */
        $apiTestFeedbackBuilder = $this->module->getService(ApiTestFeedbackBuilder::class);
        $apiTestFeedbackBuilder->setTestKey($testKey);
        $apiTestFeedbackBuilder->setLiveKey($liveKey);
        $apiKeysTestInfo = $apiTestFeedbackBuilder->buildParams();

        $this->context->smarty->assign($apiKeysTestInfo);
        $this->ajaxRender(json_encode(
            [
                'template' => $this->context->smarty->fetch($this->module->getLocalPath() . 'views/templates/admin/api_test_results.tpl'),
            ]
        ));
    }

    private function validateLogo()
    {
        /** @var CreditCardLogoProvider $creditCardLogoProvider */
        $creditCardLogoProvider = $this->module->getService(CreditCardLogoProvider::class);
        $target_file = $creditCardLogoProvider->getLocalLogoPath();
        $isUploaded = 1;
        $returnText = '';

        if (!isset($_FILES['fileToUpload']) || UPLOAD_ERR_OK !== $_FILES['fileToUpload']['error']) {
            echo json_encode(['status' => 0, 'message' => $this->module->l('No file uploaded or upload error.')]);

            return;
        }

        // Validate the uploaded file, not the fixed destination path.
        $imageFileType = strtolower(pathinfo($_FILES['fileToUpload']['name'], PATHINFO_EXTENSION));
        if (!in_array($imageFileType, ['jpg', 'jpeg', 'png'], true)) {
            $returnText = $this->module->l('Upload a .jpg or .png file.');
            $isUploaded = 0;
        }

        if (1 === $isUploaded) {
            $imageInfo = getimagesize($_FILES['fileToUpload']['tmp_name']);
            if (false === $imageInfo) {
                $returnText = $this->module->l('Invalid image file.');
                $isUploaded = 0;
            } elseif ($imageInfo[0] > 256 || $imageInfo[1] > 64) {
                $returnText = $this->module->l('Image dimensions must be maximum 256x64 pixels.');
                $isUploaded = 0;
            }
        }

        if (1 === $isUploaded) {
            if (move_uploaded_file($_FILES['fileToUpload']['tmp_name'], $target_file)) {
                $returnText = basename($_FILES['fileToUpload']['name']);
            } else {
                $isUploaded = 0;
                $returnText = $this->module->l('Something went wrong when uploading your logo.');
            }
        }

        echo json_encode(['status' => $isUploaded, 'message' => $returnText]);
    }

    private function updateFixedPaymentFeePrice(): void
    {
        $paymentFeeTaxIncl = (float) Tools::getValue('paymentFeeTaxIncl');
        $paymentFeeTaxExcl = (float) Tools::getValue('paymentFeeTaxExcl');
        $taxRulesGroupId = (int) Tools::getValue('taxRulesGroupId');

        if ($taxRulesGroupId < 1) {
            $this->ajaxRender(
                json_encode([
                    'error' => true,
                    'message' => $this->module->l('Missing tax rules group ID'),
                ])
            );

            return;
        }

        /** @var TaxCalculatorProvider $taxCalculatorProvider */
        $taxCalculatorProvider = $this->module->getService(TaxCalculatorProvider::class);

        /** @var Context $context */
        $context = $this->module->getService(Context::class);

        $taxCalculator = $taxCalculatorProvider->getTaxCalculator(
            $taxRulesGroupId,
            $context->getCountryId(),
            0
        );

        if ($paymentFeeTaxIncl == 0) {
            $paymentFeeTaxIncl = $taxCalculator->addTaxes($paymentFeeTaxExcl);
        }

        if ($paymentFeeTaxExcl == 0) {
            $paymentFeeTaxExcl = $taxCalculator->removeTaxes($paymentFeeTaxIncl);
        }

        $this->ajaxRender(
            json_encode([
                'error' => false,
                'paymentFeeTaxIncl' => NumberUtility::toPrecision(
                    $paymentFeeTaxIncl,
                    NumberUtility::FLOAT_PRECISION
                ),
                'paymentFeeTaxExcl' => NumberUtility::toPrecision(
                    $paymentFeeTaxExcl,
                    NumberUtility::FLOAT_PRECISION
                ),
            ])
        );
    }

    private function denyWithoutOrderEditRight(): bool
    {
        if ((new CanEditOrders())->verify($this->context->employee)) {
            return false;
        }

        $this->ajaxRender(json_encode([
            'success' => false,
            'message' => $this->trans('You do not have permission to edit this.', [], 'Admin.Notifications.Error'),
        ]));

        return true;
    }

    private function processRefund(): void
    {
        if ($this->denyWithoutOrderEditRight()) {
            return;
        }

        try {
            $transactionId = Tools::getValue('transactionId');
            $refundAmount = (float) Tools::getValue('refundAmount') ?: null;
            $orderLineId = Tools::getValue('orderline') ?: null;
            $orderId = (int) Tools::getValue('orderId') ?: null;
            $quantity = Tools::getValue('quantity') ? (int) Tools::getValue('quantity') : null;
            $refundType = Tools::getValue('refundType') ?: null;
            if ($quantity !== null && $quantity < 1) {
                $quantity = null;
            }

            /** @var OrderTransactionGuard $orderTransactionGuard */
            $orderTransactionGuard = $this->module->getService(OrderTransactionGuard::class);

            if (!$orderTransactionGuard->belongsToCart((string) $transactionId, (int) Cart::getCartIdByOrderId((int) $orderId))) {
                $this->ajaxRender(json_encode([
                    'success' => false,
                    'message' => $this->module->l('This payment does not belong to the order.'),
                ]));

                return;
            }

            /** @var RefundService $refundService */
            $refundService = $this->module->getService(RefundService::class);

            $status = $refundService->handleRefund($transactionId, $refundAmount, $orderLineId, $quantity, $orderId, $refundType);

            $this->ajaxRender(json_encode($status));
        } catch (\Throwable $e) {
            $this->ajaxRender(
                json_encode([
                    'success' => false,
                    'message' => $this->module->l('An error occurred while processing the request.'),
                    'error' => $e->getMessage(),
                ])
            );
        }
    }

    private function processShip(): void
    {
        if ($this->denyWithoutOrderEditRight()) {
            return;
        }

        $orderId = (int) Tools::getValue('orderId');
        $orderLines = Tools::getValue('orderLines') ?: [];
        $tracking = Tools::getValue('tracking');
        $orderlineId = Tools::getValue('orderline');
        $quantity = Tools::getValue('quantity') ? (int) Tools::getValue('quantity') : null;
        if ($quantity !== null && $quantity < 1) {
            $quantity = null;
        }

        try {
            $order = new Order($orderId);

            /** @var PaymentMethodRepositoryInterface $paymentMethodRepo */
            $paymentMethodRepo = $this->module->getService(PaymentMethodRepositoryInterface::class);
            $transactionId = $paymentMethodRepo->getPaymentBy('order_id', (string) $orderId)['transaction_id'];

            /** @var ShipService $shipService */
            $shipService = $this->module->getService(ShipService::class);
            $status = $shipService->handleShip($transactionId, $orderlineId, $tracking, $quantity);

            $this->ajaxRender(json_encode($status));
        } catch (\Throwable $e) {
            $this->ajaxRender(
                json_encode([
                    'success' => false,
                    'message' => $this->module->l('An error occurred while processing the request.'),
                    'error' => $e->getMessage(),
                ])
            );
        }
    }

    private function getShipmentInfo(): void
    {
        $orderId = (int) Tools::getValue('orderId');

        try {
            $order = new Order($orderId);

            if (!Validate::isLoadedObject($order)) {
                $this->ajaxRender(json_encode(['success' => false]));

                return;
            }

            /** @var ShipmentServiceInterface $shipmentService */
            $shipmentService = $this->module->getService(ShipmentServiceInterface::class);
            $shipmentInfo = $shipmentService->getShipmentInformation($order->reference);

            if (!empty($shipmentInfo['tracking'])) {
                $this->ajaxRender(json_encode([
                    'success' => true,
                    'tracking' => $shipmentInfo['tracking'],
                ]));

                return;
            }

            $this->ajaxRender(json_encode(['success' => true, 'tracking' => null]));
        } catch (\Throwable $e) {
            $this->ajaxRender(json_encode(['success' => false]));
        }
    }

    private function processCapture(): void
    {
        if ($this->denyWithoutOrderEditRight()) {
            return;
        }

        $orderId = (int) Tools::getValue('orderId');
        $captureAmount = Tools::getValue('captureAmount') ?: null;

        try {
            $order = new Order($orderId);

            /** @var PaymentMethodRepositoryInterface $paymentMethodRepo */
            $paymentMethodRepo = $this->module->getService(PaymentMethodRepositoryInterface::class);
            $transactionId = $paymentMethodRepo->getPaymentBy('order_id', (string) $orderId)['transaction_id'];

            /** @var CaptureService $captureService */
            $captureService = $this->module->getService(CaptureService::class);

            $amount = $captureAmount ? (float) $captureAmount : $order->total_paid;
            $status = $captureService->handleCapture($transactionId, $amount, $orderId);

            $this->ajaxRender(json_encode($status));
        } catch (\Throwable $e) {
            $this->ajaxRender(
                json_encode([
                    'success' => false,
                    'message' => $this->module->l('An error occurred while processing the request.'),
                    'error' => $e->getMessage(),
                ])
            );
        }
    }

    private function processCancel(): void
    {
        if ($this->denyWithoutOrderEditRight()) {
            return;
        }

        $orderId = (int) Tools::getValue('orderId');
        $orderlineId = Tools::getValue('orderline') ?: null;
        $quantity = Tools::getValue('quantity') ? (int) Tools::getValue('quantity') : null;
        if ($quantity !== null && $quantity < 1) {
            $quantity = null;
        }

        try {
            $order = new Order($orderId);

            /** @var PaymentMethodRepositoryInterface $paymentMethodRepo */
            $paymentMethodRepo = $this->module->getService(PaymentMethodRepositoryInterface::class);
            $transactionId = $paymentMethodRepo->getPaymentBy('order_id', (string) $orderId)['transaction_id'];

            /** @var CancelService $cancelService */
            $cancelService = $this->module->getService(CancelService::class);
            $status = $cancelService->handleCancel($transactionId, $orderlineId, $quantity);

            $this->ajaxRender(json_encode($status));
        } catch (\Throwable $e) {
            $this->ajaxRender(
                json_encode([
                    'success' => false,
                    'message' => $this->module->l('An error occurred while processing the request.'),
                    'error' => $e->getMessage(),
                ])
            );
        }
    }

    private function retrieveOrderInfo(): void
    {
        $orderId = (int) Tools::getValue('orderId');

        try {
            $order = new Order($orderId);

            /** @var PaymentMethodRepositoryInterface $paymentMethodRepo */
            $paymentMethodRepo = $this->module->getService(PaymentMethodRepositoryInterface::class);
            $transaction = $paymentMethodRepo->getPaymentBy('order_id', (string) $orderId);

            if (!$transaction) {
                $this->ajaxRender(
                    json_encode([
                        'success' => false,
                        'message' => $this->module->l('No Mollie transaction found for this order.'),
                    ])
                );

                return;
            }

            $transactionId = $transaction['transaction_id'];
            $this->module->setApiClientForTransaction($transactionId);

            if (!$this->module->getApiClient()) {
                $this->ajaxRender(
                    json_encode([
                        'success' => false,
                        'message' => $this->module->l('Unable to connect to Mollie API.'),
                    ])
                );

                return;
            }

            /** @var ApiService $apiService */
            $apiService = $this->module->getService(ApiService::class);

            $mollieApiType = TransactionUtility::isOrderTransaction($transactionId) ? 'orders' : 'payments';

            if ($mollieApiType === 'orders') {
                $orderInfo = $this->module->getApiClient()->orders->get($transactionId);
                $isShipping = $orderInfo->status === 'completed';
                $isCaptured = $orderInfo->isPaid();
                $isRefunded = $orderInfo->amountRefunded->value > 0;
                $isCanceled = $orderInfo->status === 'canceled';

                $response = [
                    'success' => true,
                    'isShipping' => $isShipping,
                    'isCaptured' => $isCaptured,
                    'isRefunded' => $isRefunded,
                    'isCanceled' => $isCanceled,
                    'orderStatus' => $orderInfo->status ?? null,
                ];
            } else {
                $paymentInfo = $this->module->getApiClient()->payments->get($transactionId);
                $isShipping = false;
                $isCaptured = false;

                $isCaptured = $paymentInfo->isPaid();
                $isRefunded = $paymentInfo->amountRefunded->value > 0;

                $response = [
                    'success' => true,
                    'isShipping' => $isShipping,
                    'isCaptured' => $isCaptured,
                    'isRefunded' => $isRefunded,
                    'orderStatus' => $paymentInfo->status ?? null,
                ];
            }

            $this->ajaxRender(json_encode($response));
        } catch (Exception $e) {
            $this->ajaxRender(
                json_encode([
                    'success' => false,
                    'message' => $this->module->l('An error occurred while retrieving order information.'),
                    'error' => $e->getMessage(),
                ])
            );
        }
    }
}
