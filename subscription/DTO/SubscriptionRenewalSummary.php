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

namespace Mollie\Subscription\DTO;

if (!defined('_PS_VERSION_')) {
    exit;
}

class SubscriptionRenewalSummary
{
    /** @var float */
    private $amount;
    /** @var string */
    private $interval;
    /** @var string */
    private $startDate;

    public function __construct(float $amount, string $interval, string $startDate)
    {
        $this->amount = $amount;
        $this->interval = $interval;
        $this->startDate = $startDate;
    }

    public function getAmount(): float
    {
        return $this->amount;
    }

    public function getInterval(): string
    {
        return $this->interval;
    }

    public function getStartDate(): string
    {
        return $this->startDate;
    }
}
