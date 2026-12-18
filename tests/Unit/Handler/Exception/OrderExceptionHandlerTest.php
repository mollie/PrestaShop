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

namespace Mollie\Tests\Unit\Handler\Exception;

use Mollie\Api\Exceptions\ApiException;
use Mollie\Exception\OrderCreationException;
use Mollie\Handler\Exception\OrderExceptionHandler;
use PHPUnit\Framework\TestCase;

class OrderExceptionHandlerTest extends TestCase
{
    /**
     * @dataProvider apiExceptionDataProvider
     */
    public function testHandleMapsApiExceptionToOrderCreationCode($detail, $field, $expectedCode)
    {
        $apiException = new ApiException('Error executing API call (422: Unprocessable Entity): ' . $detail, 422, $field);

        $result = (new OrderExceptionHandler())->handle($apiException);

        $this->assertInstanceOf(OrderCreationException::class, $result);
        $this->assertSame($expectedCode, $result->getCode());
    }

    public function apiExceptionDataProvider()
    {
        return [
            'unsupported currency' => [
                'The currency is not supported by this payment method',
                'amount.currency',
                OrderCreationException::CURRENCY_NOT_SUPPORTED,
            ],
            'unsupported currency on the Orders API' => [
                'The currency is not supported by this payment method',
                'payment.amount.currency',
                OrderCreationException::CURRENCY_NOT_SUPPORTED,
            ],
            'billing phone' => [
                'The phone number is invalid',
                'billingAddress.phone',
                OrderCreationException::WRONG_BILLING_PHONE_NUMBER_EXCEPTION,
            ],
        ];
    }
}
