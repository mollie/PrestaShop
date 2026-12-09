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
// A one page checkout reloads only its payment methods when the address or carrier changes, so
// the renewal block above them is fetched again to match the new delivery address.
$(document).ready(function () {
  var request = null;

  function refreshRenewal() {
    if (request) {
      request.abort();
    }

    request = $.get(mollieSubscriptionRenewalUrl).done(function (html) {
      $('#mollie-subscription-renewal').replaceWith(html);
    });
  }

  prestashop.on('opcPaymentMethodsUpdated', refreshRenewal);
  prestashop.on('opcPaymentMethodsRefreshed', refreshRenewal);
});
