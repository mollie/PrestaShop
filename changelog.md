![Mollie](https://www.mollie.nl/files/Mollie-Logo-Style-Small.png)

# Changelog #

## Changes in release 6.4.9
+ Fixed the order confirmation email sent after payment showing the main product reference for every size or color, instead of the reference of the combination the customer ordered
+ Fixed the order confirmation email sent when the order is paid not including the invoice PDF, also for each order of a split cart, when invoices are enabled
+ Fixed subscription emails (payment failed, subscription cancelled, carrier updated) showing the product and total price as 0 or cut off, for example €1 instead of €1.234,56
+ Fixed "Resend payment link" in the Orders list showing an error page on PrestaShop 9 instead of emailing the customer a new payment link
+ Fixed "Resend payment link" still being offered on orders cancelled in the back office, which emailed the customer a link to pay a cancelled order. Orders cancelled because the payment expired or failed keep the option
+ Fixed the Mollie payment history in the order page and the date in the order emails showing the date without the time on PrestaShop 8
+ Fixed the payment webhook failing on every retry, and the order never being updated, when Mollie reports a payment without a payment method, for example before the shopper picked one on the Mollie payment page
+ Improved payment validation when updating orders
+ Improved back office permission handling for order actions
+ Improved protection of API credentials in the back office
+ Improved back office permission handling for the module's pages
+ Fixed Riverty and Billink orders being marked as paid before the payment was captured, and added the option to capture them automatically when the order reaches a chosen status, like for card and Klarna payments
+ Fixed the payment fee VAT using the shop's default country rate instead of the customer's address, so customers in other countries were charged the wrong VAT on the fee
+ Fixed the fixed payment fee and the maximum fee being charged unconverted when the shopper pays in a currency other than the shop's default, and the Payment fees settings now say the amounts are in the shop's default currency
+ Fixed checkout showing a negative total and the payment failing to start when a payment method's negative fee (discount) was as large as the cart, such a method is now hidden for that cart
+ Fixed the order page offering a refund on a payment that was only authorized and not captured yet, for example a card payment with manual capture, which then failed with "The order could not be refunded!". The refund is now available once the payment is captured, and the page says so
+ Fixed the Mollie block on the order page leaving out the payment fee for Payments API orders, a negative fee is shown as a discount
+ Fixed the order page asking to confirm a capture of the full order amount when a smaller amount was entered. The confirmation now names the amount, and for card payments warns that the rest of the authorization will be released
+ Fixed a partial capture of a card or Klarna payment marking the order as Payment accepted. The order now moves to the new "Partially captured by Mollie" status, which can be mapped in Advanced Settings, and its payment shows the amount actually captured
+ Restored the "Skip this status" choice in the Advanced Settings order status mapping (all statuses except Awaiting, Open, Authorized and Paid, which orders are created in), so the module can again leave the order status unchanged for a Mollie payment status
+ Fixed a module reset or reinstall adding a new duplicate Mollie order status every time Chargeback or Partially refunded was set to "Skip this status" or its status was deleted; the existing Mollie status is reused. An upgrade from a version before 5.3.0 now keeps "Skip this status" on those two
+ Fixed a multistore shop getting the default settings only in the store selected during install or reset, so the other stores had no status for paid, open and canceled payments and their paid orders stayed in "Awaiting Mollie payment". Every store now gets the defaults, and a store added later uses them too. Shops that are already affected are fixed by resetting the module
+ The subscription FAQ now sits in a collapsible section at the bottom of the Subscriptions tab instead of a separate tab, and its carrier tip now points to the right setting. Old links to the FAQ page open the Subscriptions tab
+ Fixed shoppers being able to pay for a subscription product with a payment method from another module, such as bank wire or cash on delivery, which created the order without ever starting the subscription. A cart with a subscription product now only offers Mollie payment methods (PrestaShop 8.0 and later)
+ The payment step now shows how much a subscription will charge on each renewal, how often and from which date, delivery included, so shoppers know the recurring amount before they pay. When the subscription carrier cannot deliver to the shopper's address, checkout says so and Mollie payment methods are not offered, instead of taking a payment for a subscription that could never be created
+ Fixed the back office Orders page taking minutes to load on PrestaShop 1.7.7 and later for shops with a large order history and only a few Mollie payments, and listing an order twice when its cart had more than one Mollie payment
+ Fixed the checkout staying unresponsive for several seconds after the page appeared, for example ignoring a carrier change, while the Mollie card and Express Component scripts were loading
+ Express checkout (beta) can now show on the cart page and at the start of checkout, where the wallet collects the shopper's email, addresses and carrier, so a visitor can pay without filling in the checkout. New installs show it everywhere, shops that upgrade keep it on the payment step only and can turn on the new places in Advanced Settings
+ Express checkout now follows the module limits set in Payment > Preferences (currencies, countries, customer groups and carriers)
+ Fixed texts showing in English in shops that run in another language, including the express checkout block, the Apple Pay payment sheet lines, the per-shop notices, the subscription email subjects and the order cancel messages. Greek, Estonian, Icelandic and Slovak shops also get the order panel and its refund, capture and cancel dialogs translated
+ The Save button on Advanced Settings and on each payment method now stays at the bottom of the screen while scrolling, shows whether there are unsaved changes and offers a Discard option
+ Fixed shoppers being told "Your payment was not successful" and receiving the failed payment email when the payment had gone through, but the shop took more than 30 seconds to process Mollie's confirmation, which led shoppers to pay a second time. They now see that the confirmation has not arrived yet, without a button to order again. The order and its confirmation email are created as soon as the shop processes the confirmation, and reloading the page then opens the order confirmation. The failure message is kept for payments Mollie reports as failed, canceled or expired
+ Fixed the payment method country restrictions and the payment fee tax rules group looking empty after saving on PrestaShop 9, so saved countries could not be removed or changed
+ Refunds, captures, shipments and payment updates keep working for orders paid with an API key the shop no longer uses, for example after each store of a multistore gets its own Mollie API key. The module now keeps the previous keys of each store, encrypted
+ The saved API key history now stays when the module is reset or reinstalled, so orders paid with earlier keys keep working afterwards. Merchants who stop using Mollie should revoke their API keys in the Mollie Dashboard
+ Vipps and MobilePay now work on Mollie's new card-based model: shown only for EUR, GBP, DKK, NOK, SEK and USD carts, with a currency notice in the payment method settings

## Changes in release 6.4.8
+ Fixed the back office Orders page crashing when the shop has a Mollie order from 2023 with a dot in its reference, for example ord_1.zih1s5
+ Fixed a duplicate Apple Pay Direct element on product pages, which left an empty gap below the product buttons
+ Fixed payments failing to start for products whose friendly URL contains characters such as °, º, € or Chinese and Arabic text, when accented URLs are enabled
+ The module now declares support for PrestaShop 1.7.6 up to the last 9.x version, as PrestaShop's technical standards require, instead of accepting any future PrestaShop version
+ Fixed the Apple Pay Direct sheet offering carriers the product may not ship with, or that are not available to the shopper's customer group, so the sheet now rejects addresses the normal checkout cannot deliver to
+ Fixed Apple Pay Direct accepting payments below the shop's minimum purchase total, the sheet now shows the same minimum amount message as the cart page
+ Fixed the Apple Pay Direct sheet showing a 0.00 total for products that cannot be ordered (out of stock, not available for order, below their minimum quantity or catalog mode), the sheet now says why the product cannot be ordered
+ The Order Status Mapping and Order Status Emails sections in Advanced Settings now start collapsed with a summary in the header, so the rest of the page and the Save button are easier to reach
+ Fixed checkout showing no carriers after the shopper closed the Apple Pay Direct sheet on the cart page and continued with the normal checkout
+ Fixed the Apple Pay Direct sheet on the cart page adding an extra plain copy of each customized product to the cart
+ Added a switch in Advanced Settings to show or hide the PrestaShop Account and CloudSync setup on the API configuration page. New installs have it off, shops that upgrade keep it on

## Changes in release 6.4.7
+ Fixed the payment email checkbox missing when creating an order in the back office, on shops that upgraded from an older version
+ Fixed switching between Test and Live modes changing the mode even when the stored API key was rejected, which removed Mollie from the checkout while the back office still showed the previous mode
+ Apple Pay Direct now assigns each order to the shopper completing the payment
+ Fixed Apple Pay Direct orders being created without a phone number, the phone from the customer's Apple Wallet is now saved on the delivery and invoice address
+ Fixed the Apple Pay Direct sheet keeping the previous country's VAT and shipping tax after the shopper changed the delivery address to another country
+ The Apple Pay Direct sheet now lists products, discount, VAT, shipping, gift wrapping and payment fee above the total, so the amount no longer looks different from the product page
+ Fixed Apple Pay Direct on the cart page removing the shopper's voucher code and charging the full price
+ Fixed Mollie payment methods not showing at checkout when the shop language is Norwegian, Chinese, Serbian or another language Mollie does not support
+ Credit card field messages and the Apple Pay Direct button now follow the shop language for Norwegian shops instead of falling back to English
+ Apple Pay Direct session validation failures are now recorded in the Mollie log with the reason, for example a missing or invalid live API key, and the browser only shows the reason when Debug mode is on
+ Fixed discounts being added to the order a second time, and voucher stock used twice, when the order confirmation email is sent after payment
+ The Mollie panel on the order page now lists the order's discounts for Payments API orders
+ Fixed card payments made with Apple Pay on the Mollie payment page being refunded automatically when Apple Pay and Card have different payment fees
+ The module can now be installed with Composer, and the settings pages explain when module files are missing instead of staying blank
+ Fixed the subscription details page not opening for products without an image
+ Fixed the payment fee not being shown at checkout on the Hummingbird theme and the one page checkout, the fee now appears next to the method and in the order total
+ Added a Mollie payment history timeline to the order page for Payments API orders, including pending, open, expired and failed payments, and the amount Mollie releases or still holds for capture after a partial manual capture
+ The order page now fetches a Payments API payment from Mollie once instead of up to three times
+ Fixed checkout failing when an automatic free shipping cart rule applies to a paid carrier
+ Fixed PHP deprecation notices filling the error log on every page load on PHP 8.4 and 8.5, and made the module ready to load on PHP 9
+ Fixed the API Configuration page showing an empty API key field after an upgrade, when a stored key fails the current format check
+ New: Mollie Express Component, one-tap Apple Pay, Google Pay and PayPal buttons on the checkout payment step, switched on under Advanced Settings with a button switch per wallet on the Payment Methods page (live mode only, Mollie activates it per account)
+ Updated the Apple Pay domain verification file, shops that serve the previous Mollie file get the new one when the module is upgraded from the back office or the Apple Pay settings are saved
+ Fixed an order paid with another payment method being cancelled when the same cart had an abandoned Pay by Bank payment

## Changes in release 6.4.6.1
+ Improved payment validation when creating orders

## Changes in release 6.4.6
+ Apple Pay now works on desktop in Chrome, Edge and Firefox through Apple's QR code flow, and Apple Pay Direct prices shipping per delivery zone
+ Apple Pay Direct now works in test mode, with a warning when the live API key it needs is missing
+ Added a Payment overview page for failed, cancelled and expired payments, and customers whose payment fails now return to the shop immediately
+ Test payment method settings can now be copied to Live when switching the API key
+ Added an {order.id} placeholder to the payment description for the numeric PrestaShop order ID
+ The payment methods list now scrolls automatically while a method is being dragged
+ Fixed credit card fields not loading at checkout on the Hummingbird theme
+ Translated the order page Mollie panel into Latvian and Romanian
+ Fixed back office menu and settings tab names appearing in the wrong language after an upgrade
+ Fixed the back office Payment Methods and Logs tab names staying in English for Greek, Estonian, Icelandic, Latvian, Romanian and Slovak
+ Fixed the order confirmation email subject being sent in English instead of the order's language
+ Fixed the Mollie order confirmation email appending a wrong attribute to product names
+ Fixed granting a profile View access to the Mollie menu not being saved
+ Fixed the module's back office styles conflicting with other modules' styles
+ Fixed PHP deprecation notices on PHP 8.1 and newer when creating a payment
+ Fixed a fatal error when upgrading the module from a version older than 5.3.0
+ The cart page's "Shipping" and "Total (tax incl.)" lines now follow the Apple Pay Direct sheet as the shopper switches delivery option
+ Fixed the Apple Pay Direct sheet closing with no message when a payment was refused, shoppers now see the reason and can pick another address
+ Apple Pay Direct refusals are now recorded in the Mollie log with the delivery country and the reason
+ Fixed Apple Pay Direct accepting delivery addresses no carrier can ship to, the payment sheet now rejects the address instead of showing "No carriers" with a 0.00 total
+ Fixed Apple Pay Direct sheet naming the merchant "mollie" instead of the shop name once a shipping method was selected

## Changes in release 6.4.5
+ New payment method: Wero, available on the Payments API
+ New payment method: Billink, available on the Payments API for consumer purchases up to 2,500.00 EUR
+ Payment methods the module does not support are now flagged as unsupported in the back office and can no longer be enabled or reach checkout
+ Fixed inconsistent payment method label on orders, card payments showed the internal method id instead of the payment method name
+ Fixed the payment method name stored on order payment records for Bancomat Pay, Przelewy24 and Swish
+ Wallet payments are now labelled with the method that settled them and the wallet used, for example "Card (Apple Pay)"
+ Added shipping method exclusion list for Apple Pay Direct
+ Blocked Mollie settings edits while the back office is set to "All stores" or a shop group, the settings are stored per shop and now require a single shop to be selected
+ Fixed "On backorder (paid)" status not being set when a product is ordered at exactly 0 stock, including instant-payment methods such as iDEAL and cards
+ Fixed payment method restriction diagnostics filling up the PrestaShop log table on every checkout page render
+ Fixed total_paid_real staying 0 on bank transfer orders after the payment is completed
+ Fixed free shipping vouchers causing a Mollie API 422 amount error at checkout, and wrong order line amounts when no payment fee is configured
+ Fixed credit card payments failing with a Mollie API 422 amount error when a payment surcharge is active and prices are rounded per line
+ Fixed Apple Pay Direct failing to complete guest payments, the shipping address selected in the Apple Pay sheet was dropped from the cart before the order was created
+ Fixed Apple Pay Direct creating fictitious "ApplePay" placeholder addresses and guest records on customer accounts
+ Prevented Apple Pay Direct from overwriting a registered customer's saved name and email
+ Fixed Apple Pay Direct authorization so cart operations only affect the caller's own session cart
+ Fixed subscription authorization so customers can only cancel or change the payment method of their own subscriptions
+ Hardened the module against the PrestaShop security requirements
+ Redesigned the refund and capture panel on the back office order page
+ Added a "View in Mollie" link on the order page and in the Orders list to open a payment directly in the Mollie dashboard
+ Translated the "View in Mollie" link into all supported back office languages
+ Added the missing back office and checkout translations across all supported languages

## Changes in release 6.4.4
+ Added bank transfer due date configuration
+ Added Segment analytics tracking for module and payment events
+ Added Bulgarian translations
+ Fixed Apple Pay not displaying at checkout on PrestaShop 9
+ Fixed Apple Pay Direct button on the product page in the Hummingbird theme
+ Fixed Payments API per-line Refund button not updating after a successful refund
+ Surfaced a clearer message when Mollie rejects a refund as a duplicate of a recent one
+ Fixed refund confirmation modal amount to reflect selected quantity for multi-unit order lines
+ Fixed payment method ordering mismatch between admin panel and checkout page
+ Fixed VAT amount being off by 1–2 cents on high-value order lines causing Mollie API 422 errors
+ Hid "Refund All" button for Klarna and other authorizable Orders API payments until at least one line is shipped
+ Disabled bulk Refund / Ship / Cancel buttons based on order state on the admin order page
+ Allowed shipping orders created on the Orders API while using the Payments API
+ Removed the Trustly payment method
+ Removed the settlement amount from order details
+ Unified the payment return flow
+ Improved order description update logic and adjusted resource logging
+ Added diagnostic logging when a payment method is hidden by a restriction
+ Resolved PrestaShop Validator findings (errors, licenses, security)

## Changes in release 6.4.3
+ Fixed Payment API race condition causing false "payment failed" errors
+ Fixed rounding distribution for whole-number differences in order line amounts
+ Fixed Apple Pay Direct payment when country is not active in shop
+ Fixed geolocation and webhook handling with inactive country
+ Fixed back office order creation on failed description update
+ Fixed Pay by Bank cancellation with cart restoration
+ Fixed Pay by Bank transaction ID update on open bank status
+ Normalized typographic Unicode characters in address fields to prevent Mollie API 422 errors
+ Added Apple Pay domain association check with settings banner
+ Added phone number validation for invalid E.164 formats
+ Added email sanitization for unsupported characters
+ Added Croatian and Lithuanian translations
+ Improved admin order page rendering
+ Improved front office subscription tab handling
+ Improved company name validation by replacing special characters
+ Redirected bank transfer to order confirmation instead of custom page

## Changes in release 6.4.2
+ Multiple Apple Pay Direct improvements and stability fixes
+ Added pending payment status handling
+ Fixed negative surcharge amounts
+ Disabled Google Pay on module upgrade
+ Improved error logging
+ Minor fixes

## Changes in release 6.4.1
+ Fixed issues with upgrade
+ Fixed payment fee calculation on checkout page
+ Fixed payment fee not displaying when maximum fee is set to 0
+ Re-added payment method title translations
+ Fixed partial refunds incorrectly triggering full refunds
+ Added pre-translated email templates for FR, DE, ES, NL, IT languages
+ Removed unused Sentry error tracking code
+ Fixed errors in logs when changing order statuses of Payments API orders
+ Fixed template path in subscription account hook breaking theme overrides

## Changes in release 6.4.0
+ Back-office re-design
+ Compatibility with Captures on Payments API
+ Removed Billie payment method validations
+ Multiple vouchers compatibility
+ New payment method: Vipps (beta)
+ New payment method: MobilePay (beta)
+ Minor fixes

## Changes in release 6.3.1 ##
+ Improved API key validation
+ Added Bizum payment method
+ Added Vipps payment method
+ Fixed minor issues with PrestaShop 9 compatibility

## Changes in release 6.3.0 ##
+ Apple Pay Direct fixed
+ Added DK, FI, PL, SE, NO, PT, CZ, SI, HU, ES translations
+ Added "Quarterly" subscription option
+ Added feature to send mail on failed payment
+ Fixed minor issues

## Changes in release 6.2.9 ##
+ Pay By Bank creates order with open status
+ Customer group restriction for payment methods
+ Remove unsupported characters in Product URL
+ Payments fees are now visibile in order confirmation page & email
+ Minor improvements

## Changes in release 6.2.8.1 ##
+ Fixed payment sorting problem in back office

## Changes in release 6.2.8 ##
+ Fixed issue with failing to find customer address in checkout
+ The Trustly payment method in the Mollie admin settings is now clearer
+ New payment method: Swish
+ Minor improvements

## Changes in release 6.2.7 ##
+ Switched API keys places to match Mollie Dashboard
+ Added MBway payment method
+ Added Multibanco payment method
+ PrestaShop 9 compatibility
+ Fixed error when importing new countries into PrestaShop
+ Fixed issue with fees not adding up to cart totals
+ Failed payment now redirects to checkout

## Changes in release 6.2.6 ##
+ Improved checkout process
+ Fixed duplicate order status issue

## Changes in release 6.2.5 ##
+ Fixed issue with order status on multishop
+ Phone number validation improvements
+ Add to cart validation improvements on recurring orders
+ Code base improvements following prestashop standards

## Changes in release 6.2.4 ##
+ Workflow improvements
+ Satispay payment method added
+ Pay by Bank payment method added

## Changes in release 6.2.3 ##
+ Multi shop improvements with order states
+ Logging improvements
+ Phone field validation improvements
+ Italian language compatibility

## Changes in release 6.2.2 ##
+ Error handling improvements
+ Mobile phone fix then field is removed
+ Riverty, Trustly, Payconiq payment methods added and GiroPay removed
+ HTTP status
+ Dependencies version bump
+ Improved installation process

## Changes in release 6.2.1 ##
+ Ideal v2 payment method improvement

## Changes in release 6.2.0 ##
+ New payment methods: Bancomat and Alma
+ Apple certificate update
+ Conflicting services fix
+ Bootstrap 5 compatibility improved
+ Maximum fee field
+ Multi carrier for subscription orders added
+ Design improvements in BO
+ Improved subscription creation logic

## Changes in release 6.1.1 ##
+ Updated translations for Dutch, German, English and French languages
+ Added credit card translations for Italian and Spanish languages
+ Fixed issue where fatal exception was thrown in case of ps accounts version being too low
+ Fixed issue where in case of familyName error from mollie 502 was returned instead of 400
+ Fixed issue with credit card iframe not translating errors


## Changes in release 6.1.0 ##
+ New payment methods: Twint, Blik and Klarna
+ Added PrestaShop CloudSync support

## Changes in release 6.0.5 ##
+ Recurring order options are now in "Subscriptions" tab
+ Implemented atomic action protection for Mollie API callbacks
+ Overall improvements and bug fixes

## Changes in release 6.0.4 ##
+ New payment method: Billie.
+ Enabled mixed cart for subscription orders. Various products could be coupled with a single subscription product.
+ Overall improvements and bug fixes.

## Changes in release 6.0.3 ##
+ High priority bug fix impacting product add to cart pop-up.

## Changes in release 6.0.2 ##
+ Decoupled Apple Pay direct feature flag into product and cart separate settings.
+ Overall improvements and bug fixes.

## Changes in release 6.0.1 ##
+ Fixed payment fee tax problems and improved fee set-up process.
+ Sync Mollie components and Single click flag to the environment selected.
+ Overall improvements and bug fixes.

## Changes in release 6.0.0 ##
+ Fixed order state duplication on install when single shop instance/ multishop instances were switched during module usage.
+ Upgraded sentry logger to support PHP 8.0 version.
+ Dropped dotenv vendor package from module as it is accessible via symfony PrestaShop package.
+ Added subscriptions

## Changes in release 5.4.0 ##
+ Fixed issue where saving wrong API key would reset settings page.
+ Fixed issue where auto shipment would not work on order creation and only on status update.
+ Error logging no longer logs webhook calls. Only logg all logs webhook calls.
+ Fixed component navigation with tab when card is saved.
+ Fixed fee no longer has max amount limitation input.
+ Fixed order number update issue with klarna method.

## Changes in release 5.3.1 ##
+ Improved UI and updated translations.

## Changes in release 5.3.0 ##
+ Removed reference variables from translations.
+ Fixed issue where credit card components would throw error even taught order was created.
+ Changed country restrictions to use invoice and not delivery address when checking for country restrictions.
+ Added PS8.0.0+ compatibility.
+ Changed how secure key is generated to avoid errors.
+ Fixed issue where payment method save with multishop would break another shop payment method settings.
+ Fixed translations that were not working because of php.
+ Added street additional information when creating order.
+ Components now use language locale and not language code when looking for iso code.
+ No longer need to add profile id, now we take it from API before each call.
+ Now all inputs are disabled if API key or environment is changed.
+ Improved refund logic to only change status when refund amount is bigger then 0.
+ Added new chargeback status.
+ Fixed issue where on first settings save the positions would not save.

## Changes in release 5.2.1 ##
+ Fixed issue where orders would have duplicated lines in list if there are more than 1 transaction.
+ Fixed duplicated orders when multiple transactions are created.

## Changes in release 5.2.0 ##
+ Fixed issue where customer id was not added when using saved credit card for order API.
+ Added QR code option for bancontact payment on live mode
+ Added in3 payment method restriction for using only order API.
+ Changed webhook logic to stop tracking sentry errors when expired transaction webhook is called.
+ Phone number exception fix when number is only +
+ Fixed issue with payment fee and price display.

## Changes in release 5.1.0 ##
+ Added order refund statuses for methods that use Order API.
+ Fixed refund and cancel information text in order page.
+ Improved transaction information saving logic to avoid missing information.
+ Added http status codes and exception handle to sentry on webhook calls.
+ Fixed issue where order API would not update status if refunded.
+ Fixed issue where credit card token was not added if user is not saved.
+ No longer try to create second mollie transaction without number if first failed and if it has credit card.
+ Ignore beta releases when showing warning about new version in module.
+ Added fix for custom checkout modules and apple pay payment.

## Changes in release 5.0.1 ##
+ Fixed issue where order API refund would fail on webhook call.

## Changes in release 5.0.0 ##
+ Now we add webhook url on test shop where before if it finds test shop webhook url is not sent.
+ Fixed issue where mollie would fail to create order if address had no post code.
+ Upgraded supported php version from 5.6 to 7.0
+ Upgraded supported prestashop version from 1.6.1 to 1.7
+ Updated how lang locale is taken in checkout. Now it uses locale and not language code.
+ Removed order status list custom filter because we no longer delete our order statuses on module uninstall.
+ Updated how assets are loaded. Now we load js and css only on checkout delivery step, but we load it on DisplayHeader hook and not on ActionFrontControllerSetMedia.
+ Added payment data cleanUp before sending to mollie so that it doesn't have empty or to long inputs.
+ Added validation to check if order is already created just before creating order to avoid creating duplicated orders when webhook gets called multiple times at the same time.
+ Fixed issue where order product price would have wrong price if it didn't use default currency.
+ Added exception catch and added error message for Klarna status error when saving status when Klarna statuses are deleted.
+ Added check that doesn't allow enabling module if php version is not supported.
+ Added credit card single click logic with components.
+ Removed custom logic for local shops.
+ Added sentry validation to avoid crash if sentry breaks down.
+ Added check to avoid exception in path utility class.
+ Using single click payment without component now ask if you want to save it or use saved card.
+ Fixed issue where klarna status would be changed to klarna shipped and not completed when using default statuses for klarna.
+ Fixed issue where modules like VAT module would make mollie create wrong order prices. It was fixed by adding customer to context in webhook.
+ Fixed missing transaction id on order payments.
+ Added validation for descriptions to avoid empty spaces.

## Changes in release 4.4.3 ##
+ Bank transfer now creates order on open status.
+ Fixed issue with klarna shipping status where it was set as completed.
+ Mollie no longer validates new order email to merchant that is sent by another module.
+ Fixed issue where custom payment description wasn't working and always used order reference.
+ Added custom payment number for order API.
+ Added Klarna Pay now.
+ Improved uninstall by deleting all tables except for mollie_payments
+ Fixed few small warning that kept getting sent to sentry
+ Fixed order API all products refund functionality
+ Status is no longer updated again to paid if it already has paid status and webhook is called again.
+ Added max address restriction for mollie. (Max 100 chars)
+ Added more validations for missing API token to handle errors.
+ Fixed open status logic to use selected open status and not awaiting.
+ Removed mail switch for awaiting and open order statuses.
+ Fixed issue where creating mollie order from back office had issues
+ Fixed issue where on some payment methods refund status would not be changed after refund webhook is called
+ Fixed issue where after wrong credit card input the button got disabled.

## Changes in release 4.4.2 ##
+ Fixed payment methods translations using API in checkout
+ Updated credit card components input labels
+ Added Klarna Pay Now check to only use Order API

## Changes in release 4.4.2 ##
+ Fixed issue where order would get cancelled after payment was successful if customer had created another payment for the same cart.
+ Fixed rounding issue when creating mollie payment and there is -0.01 cent difference.
+ No longer display warnings in configuration page about cache and rounding settings.
+ Changed order creation logic for payments without fee. Now we add price that was paid and skip awaiting status.

## Changes in release 4.4.1 ##
+ Fixed order status change issue where order would change status to completed or shipped.
+ Fixed issue with order refund where order couldn't be refunded if there are some products already refunded.
+ Fixed issue where order was created without cart security key and because of that it would give warning in some cases.
+ When testing module pending status now returns to check out with a new message.
+ Fixed the issue with Bank Transfer. When selecting Bank transfer method, and waiting for bank payment to complete the method, cart will be cleared, so that the customer would not use the same cart until Bank Transfer is finished.

## Changes in release 4.4.0 ##
+ Changed when Prestashop order is created. Now order is only created after transaction is paid.
+ Fixed issue with backorder when last product is bought. It no longer changes status to backorder.
+ Mollie no longer kills other payment methods if mollie API breaks down on checkout page.

## Changes in release 4.3.1 ##
+ Fixed issue when returning to payment methods status of the backorder (not paid) was changed to backorder (paid) instead of canceled. https://github.com/mollie/PrestaShop/issues/349
+ Fixed issue with second chance email sending when form multi shop context
+ Fixed issue with payment country restrictions https://github.com/mollie/PrestaShop/issues/350
+ Fixed issue with mollie order not being created with manual creation in backoffice on PS 1.7.7.* https://github.com/mollie/PrestaShop/issues/361
+ Improved sentry to log all module issues
+ Removed Cartes Bancaires that was never used

# Changelog #
## Changes in release 4.3.0 ##
+ Added PrestaShop multistore compatability - different module configuration settings for each shop configured with multistore.
+ Added double check for Apple Pay cookie to see if its created - https://github.com/mollie/PrestaShop/issues/324
+ Fixed custom url for carriers when no tracking number is provided
+ Fixed order "Cancel" button functionality in back office
+ Fixed duplicated discount rules issue - https://github.com/mollie/PrestaShop/issues/305
+ Fixed mail alert fix with Klarna order - https://github.com/mollie/PrestaShop/issues/316
+ Fixed payment fee calculations in the checkout - https://github.com/mollie/PrestaShop/issues/332

## Changes in release 4.2.4 ##
+ Added optional custom order status for open bank transfer
+ Added the billing address parameter from Mollie API
+ Added configuration to exclude custom order status creation for Klarna https://github.com/mollie/PrestaShop/issues/296
+ Added general controller for one-page checkout modules https://github.com/mollie/PrestaShop/issues/295
+ Fixed missing currencies in checkout
+ Fixed compatibility with Guzzle v.5
+ Fixed missing order confirmation page for Klarna payments on PS 1.6
+ Fixed error returned when shop domain is unknown in segment tracker tool
+ Changed “Resend payment link” image and the text in the PS BackOffice
+ Fixed "On backorder (paid)" status when order is paid but out of stock

## Changes in release 4.2.3 ##
+ Fixed translation issues
+ Fixed security issue
+ Fixed return callback issue where order status would get changed again after page refresh
+ Changed currency check to use API calls to see if currency is supported
+ Fixed issue on PS1.7.7 where order emails didn't have product list, because tpl file has changed location
+ Improved module upgrade process
+ Fixed error handle where you would get exception if you api key got expired
+ Improved Mollie order lines rounding and fixed issue where sometimes amount would be different by few cents and that would cause mollie to deny it
+ Fixed issue where order_conf would send wrong order reference

## Changes in release 4.2.2 ##
Issues fixed:
+ Order of payment methods not saved in payment configuration screen
+ Change credit card configuration logo for PS 1.6 version
+ Total_paid_real line added to the database
+ Customer {firstname} {lastname} and {email} not displayed in order_confirmation email
+ Incorrect shop name displayed in the order_confirmation email for multistore configurations
+ Rows of products not displayed in order_confirmation email
+ Apple Pay not available in checkout for PS 1.6 version

NOTE: ING HomePay as payment method is no longer available since 1st of February 2021. More details [here](https://docs.mollie.com/changelog/v2/changelog)

## Changes in release 4.2.1 ##
New features:
+ Improved error message for the test API key validation
+ Made the custom payment title visible in the checkout

Issues fixed:
+ Error when upgrading to 4.2.* version
+ Error invalid order ID: An order ID should start with 'ord_' when changing order statuses
+ Error mol_country table empty - payment methods were not displayed
+ Slow loading of AdminOrders page
+ Components on 1.6. duplicate step for iDeal and Credit Card
+ Auto-shipment feature

## Changes in release 4.2.0 ##
New features:
+ Created setting for Klarna payment method to configure when the invoice is sent to the consumer
+ Added split transactions ID for vouchers payment method
+ Additional issues monitoring with SENTRY tool
+ Added logic to exclude payment method from checkout if min/max value is not met
+ Added Revolut as new IDEAL issuer
+ Improved translations
+ Added segment tool for analytics
+ Added additional phone number validation
+ Added Belgium to allowed countries for Klarna Pay Later payment method

Issues fixed:
+ Fixed “Test Api” button responds exception error
+ Fixed over refunding for payment methods supporting refunds for an additional €25.00 more than the original payment’s amount
+ Fixed with duplicated on error cart rules
+ Fixed BO errors translations escape
+ Fixed error 500 when submitting order: Unknown offset 0 for collection Order
+ Fixed orders 1 eur on ThirtyBees
+ Fixed “no payment methods” handling

## Changes in release 4.1.3 ##
+ Fixed payment reminder icon in BO orders page

## Changes in release 4.1.2 ##
Added compatibility with PrestaShop 1.7.7 version.
+ Fixed Mollie container issues causing services not to be retrieved.
+ Fixed Admin orders manual creation page to display checkbox when Mollie payment is chosen.
+ Added order total error messages triggered by passing maximum or not reaching minimum order total amounts.
+ Added handling for phone numbers consisting of only 0s.
+ Fixed "credit card" payment option form submission.

## Changes in release 4.1.1 ##
Release scope:
+ Restored the Klarna payment module functionalities for Mollie from the order in backoffice.
+ Fixed MYSQL issues with Mollie select query order listing.
+ Fixed the shippingAddress → organizationName and billingAdress → organizationName error.
+ Fixed the Mollie icon visibility after the module reset.
+ Fixed the module payment options positioning.
+ Added Russian Rubles as a credit card payment option.
+ Added additional translations.

## Changes in release 4.1.0 ##
+ PS1.7 - Credit card components are now indexed with tabbable feature meaning that clicking TAB in keyboard will point to next credit card input option.
+ Fixed Order creation in BO crashed page error.
+ After successful payment process memorized cart is now being removed by default. This behavior is added to ensure merchants wont have duplicated carts then
  they are not required.
+ Added sku fallback for products without names.
+ Updated translations.
+ Added voucher payment method.
+ Phone numbers without possible international code ( which does not have + in front of the number ) are not sent to mollie as delivery or billing address phone.
+ Fixed issue when uninstalling module not all mollie order statuses were deleted

## Changes in release 4.0.9 Hotfix-1 ##
+ In PS1.6 prevents double click payment method to create multiple orders
+ Fixed Order creation in BO crashed page error.

## Changes in release 4.0.9 ##
+ Improved payment settings UI. Now test and live API has separated payment settings so that you can more easily swap between test and live API.
+ Added order status field modifier that hides deleted mollie statuses in Back-office order status tab.
+ New Mollie tab logo in side bar.
+ Improved descriptions in Module configuration tab.
+ Fixed issue with order amount bigger then 1000. Mollie wouldn’t accept amount if it was displayed like 1,000.00. Now we send amount like 1000.00.
+ Fixed issue with one page checkout in PS1.6 where payments are rendered after carrier is selected.
+ Fixed issues with order API when cart has free product as gift.
+ Fixed issue where Module tab in side bar would have no style and logo if module is disabled.

## Changes in release 4.0.8 ##
+ Fixed issue where backorder paid status didn't send order_conf mail.
+ Fixed issue where order status that ended with id 0 would not get saved in mollie settings.
+ Fixed custom shipment information .
+ Refactored payment data creation to use objects instead of arrays.
+ Added single click payment.
+ Added descriptions of API methods.
+ Added API key test button.
+ Improved UX of Payments from visual side.
+ Improved UX of API from visual side.
+ Added module upgrade notice.
+ Added Mollie tab in main tabs.
+ Added custom logo for credit card payment.
+ Improved calculation logic to use Number class.
+ Added selector to control when email alert module can send new_order mail.
+ Fixed issues with refunded orders where sometimes refunded order would have partially refunded status.
+ Fixed issue with gifts and wrapping.

## Changes in release 4.0.7 ##
+ Added new order status “Completed” which is set when Mollie order is finished.
+ Added option for PS1.7 to choose when to send order_conf email to the customer.
+ Added new Mollie_payment email template that has Mollie payment link.
+ Added “Second chance email button” in admin order list. Orders with Mollie payment will have option which allows merchant to send Mollie_payment email to the customer where he can finish his order payment.
+ Added option to create order with Mollie payment from back office and send Mollie_payment mail to customer where he can finish his order.
+ Added logic where cart is saved for customer if he returns back to checkout from Mollie payment page (due to possible security vulnerabilities we removed voucher restoration if such have been added to cart).
+ Added missing translations.
+ Added functionality where merchant can exclude countries if all countries are selected for payment option.
+ Changed locale settings and fixed issue where webshop locale was not sent to mollie if option is selected.
+ Improved settings descriptions.
+ Fixed issues with credit card and order API.
+ Improved UX of Payments Enabling/Disabling function from visual side.
+ Shipping order status fixed.

## Changes in release 4.0.6 ##
+ Webhook call fail issue error 500.
+ Status duplication when payment is paid or canceled.
+ Payment method in pdf file when order is paid.
+ Return from payment screen stuck.
+ Vendor issue where in some cases it would throw error because another vendor file already has random_bytes function.
+ Tax excluded orders where the calculation were off if prices are displayed without taxes.
+ Below features added: Switch for PS1.7 that allows to choose if you want to send order_conf mail which is sent before payment is completed. Hidden order_conf mail switch for ps1.6 because it can only be disabled in core.

## Changes in release 4.0.5 ##
+ Improved payment method description in settings.
+ Fixed order transaction id when payment is accepted.
+ Removed duplicated order validation on webhook call.
+ Fixed some namespace issues.

## Changes in release 4.0.4 ##
+ Fixed issue "Automatically ship when one of these statuses is reached" wasn't working correctly.
+ Disabled order_conf email for PS1.7. To disable it for PS1.6 you need to change PS core. classes/PaymentModule.php. you should comment out line 271:
Mail::Send(intval($order->id_lang), 'order_conf', 'Order confirmation', $data, $customer->email, $customer->firstname.' '.$customer->lastname, NULL, NULL, $fileAttachment);
+ Added fix for PS1.6 hookDisplayPaymentEU where it was using wrong method ID.
+ Added fix where saving API Key would reset default order statuses.

## Changes in release 4.0.3 ##
+ Fixed upgrade cache issue where upgrading module would only work after second time.
+ Fixed guzzle conflict with other modules that have guzzle in a vendor.

## Changes in release 4.0.2 ##
+ Added index.php files.
+ Added missing license and updated the old ones.
+ Added switch to send an email when payment is accepted.

## Changes in release 4.0.0 ##
+ Fixed double order status bug - Now Order is created before payment
+ Fixed Payment Accepted email bug
+ Fixed PHP bug where sometimes the total price is incorrect
+ New UI - Created new payment methods form in General settings
+ New Order payment Fee
+ Added payment Fee to PDF Invoice if param is added
+ Now fully compatible only from PrestaShop 1.6.1.x PHP 5.6
+ Refactored shipment settings from React to jQuery and PHP
+ Removed override validation
+ Fixed order status bug when order status is not changed to a specific status that is selected in Back-office
+ Fixed email receiving bugs
+ Prestashop 1.6 error fixes and small changes
+ Fixed bugs in One Page checkout and other Prestashop 1.6 bugs

## Changes in release 3.5.5 ##
+ Updated licenses
+ Fixed bug with front office set media hook
+ Order status bug fix

## Changes in release 3.5.4 ##
+ Fixed issue where in some themes JS and CSS wouldn't load in front office.
+ Fixed issue where profile always used test mode API.
+ Fixed email issue where email wouldn't add invoice on back-order.

## Changes in release 3.5.3 ##
+ Fixed shipment information save and auto fill when shipping from admin order page.
+ Fixed auto shipment on selected statuses.
+ Removed possibility to display payments own page.
+ Added success messages in admin order page for cancel, refund and shipment options.
+ Improved error messages in front office.
+ Improved translations.
+ Improved credit card inputs to no longer click on place holder when trying to use input on mobile.
+ Improved Mollie settings to be more user friendly.

## Changes in release 3.5.2 ##
+ Added Mollie Credit cards Components for PrestaShop1.6.1.*
+ Fixed wrong API key error handle.
+ Improved cards Components display for phones.
+ Fixed bug where shipment information URL wouldn't get saved.
+ Removed wrong configurations on 3.5.2 upgrade.
+ Added warning messages if required inputs are empty or invalid.
+ Fixed invoice with price without tax.

## Changes in release 3.5.0 ##
+ Added Mollie Components for Credit cards for PrestaShop1.7.*
+ Fixed order statuses duplication.

## Changes in release 3.4.7 ##
+ Fixed tax issue when products price is displayed without tax.
+ Removed CarteSi payment method.
+ Fixed order refund, cancel and shipment in admin order page.
+ Fixed some minor issues.

## Changes in release 3.4.6 ##
+ Fixed out of stock order status issue.
+ Fixed price rounding issues.
+ Fixed Mollie email sender bug with translations.
+ Custom css only applied on front office.
+ Apple pay is only available if SSL is enabled.

## Changes in release 3.4.5 ##
+ Added description validation in BO.
+ Fixed install and uninstall issues.
+ Fixed error when opening module for the fist time after installing Mollie.
+ Added configuration deletion when uninstalling module.

## Changes in release 3.4.4 ##
+ Fixed custom CSS in advanced settings tab.
+ Fixed issue where MOLLIE_METHODS_CONFIG sometimes would get too big for database.
+ Fixed upgrade issues.
+ Fixed countries restriction issue on PS1.6 version.

## Changes in release 3.4.3 ##
+ Added country selector for each method in back-office for PS1.6-PS1.7 versions.
+ Fixed publicPath error.
+ Added new Mollie logo in back-office.

## Changes in release 3.4.2 ##
+ Fixed orders status not set in admin order page.
+ Fixed bug where setting API key would reset Mollie configurations.
+ Added MyBank payment method.

## Changes in release 3.4.1 ##
+ Fixed wrong namespace when calling vendor classes.
+ Fixed issue with admin order page JS global values.
+ Fixed bug where PayPal with payment API would trow error in admin order page.

## Changes in release 3.4.0 ##
+ Settings splitted to General settings and advanced settings tabs.
+ Added apple pay method.
+ Payment API no longer needs billing and shipping addresses.
+ Updated FR translations.
+ Fixed statuses in back-office order page.
+ Added backorder statuses for orders with out of stock products.
+ Fixed issue when ordering without taxes.
+ Moved Html code out of PHP classes.
+ Changed namespace prefix when calling vendor functions.

## Changes in release 3.3.5 ##
+ [Orders API] Support both discounts + rounding method conversions
+ [Orders API] Support rounding differences caused by discounts


## Changes in release 3.3.4 ##
+ Override default bankwire template mail variables
+ Disable displayPaymentEU hook on 1.7 (redundant for ps_legalcompliance module)
+ Prevent double Mollie order states on (re)install
+ [Payments API] Defer QR code initialization until visible
+ [Orders API] Add support for multiple payments per order
+ [Orders API] Allow more carrier configurations for auto shipping

## Changes in release 3.3.3 ##
+ Debounce payment status check on return page
+ Restore mod_php support
+ [Orders API] Add support for cumulative specific price rules


## Changes in release 3.3.2 ##
+ Improved cache handling
+ Bypass webhooks for localhost testing
+ Postcode no longer required
+ Wait on the return page for the order status to become either paid/canceled/etc. (anything but created/pending or open when method != banktransfer)
+ [Orders API] Avoid listing free items on the order product list
+ [Orders API] Fix order reference
+ [Orders API] Fix sending mails
+ [Orders API] Improved order rounding handling


## Changes in release 3.3.1 ##
+ Make Klarna Pay later. and Klarna Slice it. translatable in checkout
+ (Payments API) Add {order.reference} example to description field


## Changes in release 3.3.0 ##
+ New payment method: Klarna (switch the module to the Orders API to unlock this payment method)
+ Add support for the Orders API
+ SVG payment method icons
+ Add a fallback (use attached cacert.pem) in case the root certificates are missing from the system, so a connection with the Mollie API can still be made
+ Completely detach from the Mollie API on the configuration page and checkout; this should improve the checkout speed as well as prevent it from taking down the entire checkout during an outage.
+ (Orders API) Ship, cancel and or refund order/order lines straight from the back office
+ (Orders API) Add automatic shipment tracking
+ (Payments API) You can now add {order.reference} to the payment description.
+ (Payments API) Add support for full and partial refunds from the back office


## Changes in release 3.2.0 ##
+ Code and style changes for Addons validation

## Changes in release 3.1.0 ##
+ Compatible with PrestaShop 1.7.4
+ Separate listings for Cartes Bancaires + CartaSi
+ More locales supported
+ Fix eps/iDEAL return pages
+ Fix default PrestaShop order statuses for Mollie paid and open statuses
+ Fix shipping address passed to Mollie
+ Fix QR Codes window height check

## Changes in release 3.0.2 ##
+ Fix for permanent error reporting
+ Fix built-in module updater on PS 1.7

## Changes in release 3.0.1 ##
+ Fix for incorrect rounding of amounts > € 1.000,00 in PrestaShop 1.7

## Changes in release 3.0.0 ##
+ Added iDEAL QR Codes
+ Added auto upgrader
+ Added sortable payment methods
+ Added Mollie multi-currency
+ Fix for Issue #53 : Change "ps_orders.payment" after customer changes payment method
+ Fix for Issue #52 : Make the 'order canceled' function optional

## Changes in release 2.0.6 ##
+ Fix for Issue #54 : Error executing API call when "Send customer credentials to Mollie" is enabled

Note: To prevent confusion for those who are used to Mollie showing TBM Bank when doing a iDEAL test payment. All bank options are showing instead of TBM Bank from now on. Select a bank to make a test payment and you will be redirected to the Mollie test payment page.

## Changes in release 2.0.5 ##
+ Fix for Issue #50: 'Send webshop locale' setting results in redirect to homepage

## Changes in release 2.0.4 ##
+ fix for Issue #45 - adjusted hookDisplayAdminOrder() method

## Changes in release 2.0.3 ##
+ fix for Issue #44 - added return.tpl for Prestashop 1.7.x

## Changes in release 2.0.2 ##
+ fix for ING Home Pay

## Changes in release 2.0.1 ##
+ Compatibility with Prestashop 1.7.3.0 final

## Changes in release 2.0.0 ##
+ Compatibility with Prestashop 1.7+
+ Fix for "Frontcontroller::init - cart cannot be loaded".
+ Fix for recieving payment multiple times.
+ Added option to send customer order to Mollie metadata
+ Mollie now works in maintenance mode.
+ Improved configuration page.
+ Improved User Experience.

## Changes in release 1.3.0 ##
+ Automatically pass along the customer's email address for banktransfer payment instructions, when available.

## Changes in release 1.2.6 ##
+ Fixed incorrect install/de-install hooks.
+ Update submodule [mollie-api-php](https://github.com/mollie/mollie-api-php) to `v1.5.1`

## Changes in release 1.2.5 ##
+ Added some new translations.
+ EU Compliance module has been added.
+ Update submodule mollie-api-php to version 1.4.0.

## Changes in release 1.2.4 ##
+ Added payment description filters ({cart.id} {customer.firstname} {customer.lastname} {customer.company})
+ Update submodule mollie-api-php to version 1.3.3

## Changes in release 1.2.3 ##
+ Set default language for admin when no language set
+ Update submodule mollie-api-php to version 1.3.1

## Changes in release 1.2.2 ##
+ Fixed issue where banktransfer status didn't get updated correctly
+ Update submodule mollie-api-php to version 1.2.8

## Changes in release 1.2.1 ##
+ Fixed an issue where the country context is not set when Mollie calls the PrestaShop webhook.
+ Fixed an issue where the iDEAL issuers are not displayed correctly when using module OnePageCheckout.
+ Update submodule mollie-api-php to version 1.2.7

## Changes in release 1.2.0 ##
+ Add option to send webshop locale to Mollie to use in payment screens. This will use the
current language and country locale (In admin: Localization -> Advanced)

## Changes in release 1.1.0 ##
+ Add English and German translations
+ Save Mollie payment id (tr_xxxx) in order payment
+ Update Mollie API client to version 1.2.5, contains system compatibility checker

## Changes in release 1.0.8 ##
+ Create the order before the payment is finished when payment method is banktransfer.

## Changes in release 1.0.7 ##
+ Stop Google Analytics from listing payment provider as referrer.

## Changes in release 1.0.6 ##
+ Fixed redirect issue for cancelled payments.

## Changes in release 1.0.5 ##
+ Fixed currency issue on return page.

## Changes in release 1.0.4 ##
+ Added cart ID to payment descriptions.
+ Fixed missing keys warning.

## Changes in release 1.0.3 ##
+ Fixed error in payment method selection.
+ Prevent customers from returning to an empty cart after cancelling a payment.
+ Fixed issues with Google Analytics by using Prestashop's default return page.

## Changes in release 1.0.2 ##
+ Added 'open' order status.
+ Fixed bug where order updated twice.
+ Fixed iDEAL bank list not showing.

## Changes in release 1.0.1 ##
+ Fixed issue with custom statuses for open payments.

## Changes in release 1.0.0 ##
+ Initial release.
