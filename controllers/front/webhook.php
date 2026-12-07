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

use Mollie\Adapter\ToolsAdapter;
use Mollie\Api\Exceptions\ApiException;
use Mollie\Controller\AbstractMollieController;
use Mollie\Errors\Http\HttpStatusCode;
use Mollie\Exception\TransactionException;
use Mollie\Handler\ErrorHandler\ErrorHandler;
use Mollie\Infrastructure\Response\JsonResponse;
use Mollie\Logger\Logger;
use Mollie\Logger\LoggerInterface;
use Mollie\Service\TransactionService;
use Mollie\Utility\ExceptionUtility;
use Mollie\Utility\HashUtility;
use Mollie\Utility\TransactionUtility;

if (!defined('_PS_VERSION_')) {
    exit;
}

class MollieWebhookModuleFrontController extends AbstractMollieController
{
    private const FILE_NAME = 'webhook';

    /** @var Mollie */
    public $module;
    /** @var bool */
    public $ssl = true;
    /** @var bool */
    public $display_column_left = false;
    /** @var bool */
    public $display_column_right = false;

    /**
     * Prevent displaying the maintenance page.
     *
     * @return void
     */
    protected function displayMaintenancePage()
    {
    }

    public function initContent(): void
    {
        /** @var Logger $logger * */
        $logger = $this->module->getService(LoggerInterface::class);

        $logger->debug(sprintf('%s - Controller called', self::FILE_NAME));

        /** @var ToolsAdapter $tools */
        $tools = $this->module->getService(ToolsAdapter::class);

        if (!$this->module->getApiClient()) {
            $logger->error(sprintf('Unauthorized in %s', self::FILE_NAME));

            $this->ajaxResponse(JsonResponse::error(
                $this->module->l('Unauthorized', self::FILE_NAME),
                HttpStatusCode::HTTP_UNAUTHORIZED
            ));
        }

        if (!$tools->getValue('security_token')) {
            $logger->debug(sprintf('%s - Missing security token', self::FILE_NAME));

            $this->ajaxResponse(JsonResponse::error(
                $this->module->l('Missing security token', self::FILE_NAME),
                HttpStatusCode::HTTP_BAD_REQUEST
            ));
        }

        $transactionId = (string) $tools->getValue('id');

        if (!$transactionId) {
            $logger->error(sprintf('%s - Missing transaction ID', self::FILE_NAME));

            $this->ajaxResponse(JsonResponse::error(
                $this->module->l('Missing transaction id', self::FILE_NAME),
                HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY
            ));
        }

        $lockResult = $this->applyLock(sprintf(
            '%s-%s',
            self::FILE_NAME,
            $tools->getValue('security_token')
        ));

        if (!$lockResult->isSuccessful()) {
            $logger->info(sprintf('%s - Resource conflict', self::FILE_NAME));

            $this->ajaxResponse(JsonResponse::error(
                $this->module->l('Resource conflict', self::FILE_NAME),
                HttpStatusCode::HTTP_CONFLICT
            ));
        }

        try {
            $this->executeWebhook($transactionId);
        } catch (ApiException $exception) {
            $this->handleException($exception, HttpStatusCode::HTTP_BAD_REQUEST, 'Api request failed', $transactionId);
        } catch (TransactionException $exception) {
            $this->handleException($exception, $exception->getCode(), 'Failed to handle transaction', $transactionId);
        } catch (\Throwable $exception) {
            $this->handleException($exception, HttpStatusCode::HTTP_BAD_REQUEST, 'Failed to handle webhook', $transactionId);
        }

        $this->releaseLock();

        $logger->debug(sprintf('%s - Controller action ended', self::FILE_NAME));

        $this->ajaxResponse(JsonResponse::success([]));
    }

    /**
     * @throws Throwable
     */
    protected function executeWebhook(string $transactionId): void
    {
        /** @var TransactionService $transactionService */
        $transactionService = $this->module->getService(TransactionService::class);

        /** @var Logger $logger * */
        $logger = $this->module->getService(LoggerInterface::class);

        // Point the API client at the key that owns this transaction's order
        // (its shop's key or a key it used before) so webhooks keep working in multistore
        // and after key migrations, regardless of which shop's context is current.
        $this->module->setApiClientForTransaction($transactionId);

        if (TransactionUtility::isOrderTransaction($transactionId)) {
            $transaction = $this->module->getApiClient()->orders->get($transactionId, ['embed' => 'payments']);
        } else {
            $transaction = $this->module->getApiClient()->payments->get($transactionId);

            if ($transaction->orderId) {
                $transaction = $this->module->getApiClient()->orders->get($transaction->orderId, ['embed' => 'payments']);
            }
        }

        $cartId = $transaction->metadata->cart_id ?? 0;

        if (!$cartId) {
            $logger->error(sprintf('%s - Missing Cart ID', self::FILE_NAME), [
                'transaction_id' => $transactionId,
            ]);

            throw new \Exception(sprintf('Missing Cart ID. Transaction ID: [%s]', $transactionId), HttpStatusCode::HTTP_NOT_FOUND);
        }

        $cart = new Cart((int) $cartId);

        if (!Validate::isLoadedObject($cart)) {
            $logger->error(sprintf('%s - Cart not found', self::FILE_NAME), [
                'transaction_id' => $transactionId,
                'cart_id' => $cartId,
            ]);

            throw new TransactionException(sprintf('Cart not found. Transaction ID: [%s]', $transactionId), HttpStatusCode::HTTP_UNPROCESSABLE_ENTITY);
        }

        /** @var ToolsAdapter $tools */
        $tools = $this->module->getService(ToolsAdapter::class);

        $expectedToken = HashUtility::hash($cart->secure_key);

        if (!hash_equals($expectedToken, (string) $tools->getValue('security_token'))) {
            $logger->error(sprintf('%s - Invalid security token', self::FILE_NAME), [
                'transaction_id' => $transactionId,
            ]);

            throw new TransactionException('Invalid security token.', HttpStatusCode::HTTP_UNAUTHORIZED);
        }

        $this->setContext($cartId);

        $transactionService->processTransaction($transaction);
    }

    private function setContext(int $cartId): void
    {
        $cart = new Cart($cartId);

        // Align the shop context with the cart's shop so that, in multistore,
        // per-shop configuration (order statuses, keys, etc.) resolves against
        // the shop that owns the order rather than the default shop.
        if (Validate::isLoadedObject($cart) && $cart->id_shop) {
            Shop::setContext(Shop::CONTEXT_SHOP, (int) $cart->id_shop);
            $this->context->shop = new Shop((int) $cart->id_shop);
        }

        $this->context->currency = new Currency($cart->id_currency);
        $this->context->customer = new Customer($cart->id_customer);
        $this->context->cart = $cart;

        $deliveryAddress = new Address($cart->id_address_delivery);
        if (Validate::isLoadedObject($deliveryAddress) && $deliveryAddress->id_country) {
            $this->context->country = new Country($deliveryAddress->id_country, $this->context->language->id);
        }
    }

    private function handleException(Throwable $exception, int $httpStatusCode, string $logMessage, string $transactionId = ''): void
    {
        /** @var ErrorHandler $errorHandler */
        $errorHandler = $this->module->getService(ErrorHandler::class);

        /** @var Logger $logger * */
        $logger = $this->module->getService(LoggerInterface::class);

        $logger->error(sprintf('%s - Failed to handle webhook', self::FILE_NAME), [
            'exceptions' => ExceptionUtility::getExceptions($exception),
            'context' => [
                'transaction_id' => $transactionId,
                'httpStatusCode' => $httpStatusCode,
                'logMessage' => $logMessage,
            ],
        ]);

        $errorHandler->handle($exception, $httpStatusCode, false);
        $this->releaseLock();
        $this->ajaxResponse(JsonResponse::error(
            $this->module->l('Failed to handle webhook', self::FILE_NAME),
            $httpStatusCode
        ));
    }
}
