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
$(document).ready(function () {
  var request = null;

  function refreshRenewal() {
    if (request) {
      request.abort();
    }

    request = $.get(mollieSubscriptionRenewalUrl).done(function (html) {
      $('#mollie-subscription-renewal').replaceWith(html || '<div id="mollie-subscription-renewal"></div>');
    });
  }

  prestashop.on('opcPaymentMethodsUpdated', refreshRenewal);
  prestashop.on('opcPaymentMethodsRefreshed', refreshRenewal);
});
