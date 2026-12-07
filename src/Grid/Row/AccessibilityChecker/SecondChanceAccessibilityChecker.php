<?php
/**
 * Mollie       https://www.mollie.nl
 *
 * @author      Mollie B.V. <info@mollie.nl>
 * @copyright   Mollie B.V.
 * @license     https://github.com/mollie/PrestaShop/blob/master/LICENSE.md
 *
 * @see        https://github.com/mollie/PrestaShop
 */

namespace Mollie\Grid\Row\AccessibilityChecker;

use Mollie\Repository\OrderRepositoryInterface;
use Mollie\Repository\PaymentMethodRepositoryInterface;
use PrestaShop\PrestaShop\Core\Grid\Action\Row\AccessibilityChecker\AccessibilityCheckerInterface;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Checks if second chance email option can be visible in order list.
 */
final class SecondChanceAccessibilityChecker implements AccessibilityCheckerInterface
{
    /** @var PaymentMethodRepositoryInterface */
    public $paymentMethodRepository;

    /** @var OrderRepositoryInterface */
    private $orderRepository;

    public function __construct(
        PaymentMethodRepositoryInterface $paymentMethodRepository,
        OrderRepositoryInterface $orderRepository
    ) {
        $this->paymentMethodRepository = $paymentMethodRepository;
        $this->orderRepository = $orderRepository;
    }

    /**
     * {@inheritdoc}
     */
    public function isGranted(array $record)
    {
        $molPayment = $this->paymentMethodRepository->getPaymentBy('cart_id', (int) \Cart::getCartIdByOrderId($record['id_order']));

        if (!$molPayment) {
            return false;
        }
        if (\Mollie\Utility\MollieStatusUtility::isPaymentFinished($molPayment['bank_status'])) {
            return false;
        }

        if (empty($record['transaction_id'])) {
            return false;
        }

        return !$this->orderRepository->isCancelledByEmployee((int) $record['id_order']);
    }
}
