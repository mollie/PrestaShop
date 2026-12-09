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
    private $currencyIso;
    /** @var string */
    private $interval;
    /** @var string */
    private $startDate;

    public function __construct(float $amount, string $currencyIso, string $interval, string $startDate)
    {
        $this->amount = $amount;
        $this->currencyIso = $currencyIso;
        $this->interval = $interval;
        $this->startDate = $startDate;
    }

    public function getAmount(): float
    {
        return $this->amount;
    }

    public function getCurrencyIso(): string
    {
        return $this->currencyIso;
    }

    /**
     * One of the subscription intervals: "1 day", "1 week", "1 month", "3 months" or "12 months".
     */
    public function getInterval(): string
    {
        return $this->interval;
    }

    /**
     * Y-m-d
     */
    public function getStartDate(): string
    {
        return $this->startDate;
    }
}
