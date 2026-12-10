{**
 * Mollie       https://www.mollie.nl
 *
 * @author      Mollie B.V. <info@mollie.nl>
 * @copyright   Mollie B.V.
 * @license     https://github.com/mollie/PrestaShop/blob/master/LICENSE.md
 *
 * @see        https://github.com/mollie/PrestaShop
 * @codingStandardsIgnoreStart
 *}

<div class="panel card mollie-order-info-panel">
  <div class="panel-heading card-header">
    <img src="{$mollie_logo_path|escape:'html':'UTF-8'}" width="16" height="16" alt="Mollie logo" style="opacity: 0.8;" />
    &nbsp;<span>Mollie order - #{$order_reference|escape:'html':'UTF-8'}</span>
    {if $mollie_dashboard_url}
      <a href="{$mollie_dashboard_url|escape:'html':'UTF-8'}" class="btn btn-outline-secondary btn-sm float-right" target="_blank" rel="noopener noreferrer">
        <i class="material-icons">open_in_new</i>&nbsp;{l s='View in Mollie' mod='mollie'}
      </a>
    {/if}
  </div>
  <div class="card-body">
    {if null == $products}
    <div class="alert alert-info" role="alert">
      {l s='No products are available for this order because it was placed before Mollie version 6.4.1. You can still use the refund, capture, or ship actions.' mod='mollie'}
    </div>
    {/if}
    {if $mollie_api_type == 'payments'}
    {* Payments API is amount-based: compact refund/capture controls, each input paired with its button. *}
    {if !$history_only}
    <div class="row mollie-amount-actions">
      <div class="col-md-6">
        <div class="form-group mollie-amount-action">
          <label for="mollie-refund-amount">{l s='Refund amount (Max: %s)' sprintf=[$refundable_amount] mod='mollie'}</label>
          <div class="mollie-amount-control">
            <input type="number" step="0.01" max="{$refundable_amount|escape:'html':'UTF-8'}" class="form-control" id="mollie-refund-amount" value="{$refundable_amount|escape:'html':'UTF-8'}" {if $isRefunded || $refundable_amount <= 0}disabled{/if} />
            <button type="button" class="btn btn-primary" id="mollie-initiate-refund" {if $isRefunded || $refundable_amount <= 0}disabled{/if}>
              <i class="material-icons">replay</i> {l s='Initiate Refund' mod='mollie'}
            </button>
          </div>
          {if $payment_status == 'authorized' && $refundable_amount <= 0}
            <p class="help-block mt-1">{l s='Refund is available after the payment has been captured.' mod='mollie'}</p>
          {/if}
        </div>
      </div>
      <div class="col-md-6">
        <div class="form-group mollie-amount-action">
          <label for="mollie-capture-amount">{l s='Capture amount (Capturable: %s)' sprintf=[$capturable_amount] mod='mollie'}</label>
          <div class="mollie-amount-control">
            <input type="number" step="0.01" max="{$capturable_amount|escape:'html':'UTF-8'}" class="form-control" id="mollie-capture-amount" value="{$capturable_amount|escape:'html':'UTF-8'}" {if $isCaptured || $capturable_amount <= 0}disabled{/if} />
            <button type="button" class="btn btn-primary" id="mollie-initiate-capture" {if $isCaptured || $capturable_amount <= 0}disabled{/if}>
              <i class="material-icons">payments</i> {l s='Initiate Capture' mod='mollie'}
            </button>
          </div>
        </div>
      </div>
    </div>
    <hr />
    {/if}
    {/if}
    <table class="table table-bordered table-condensed">
      <thead>
        <tr>
          <th>{l s='Product' mod='mollie'}</th>
          <th>{l s='Price' mod='mollie'}</th>
          {if $mollie_api_type == 'orders'}
          <th>{l s='Shipped' mod='mollie'}</th>
          <th>{l s='Canceled' mod='mollie'}</th>
          <th>{l s='Refunded' mod='mollie'}</th>
          <th>{l s='Actions' mod='mollie'}</th>
          {/if}
        </tr>
      </thead>
      <tbody>
        {foreach from=$products item=product}
          {* Orders API: line-based actions kept as-is. *}
          {if isset($product->name)}
            <tr>
              <td><strong>{$product->quantity|escape:'html':'UTF-8'}x</strong> {$product->name|escape:'html':'UTF-8'}</td>
              <td>{$product->totalAmount->value|escape:'html':'UTF-8'}</td>
              <td>{$product->quantityShipped|escape:'html':'UTF-8'}</td>
              <td>{$product->quantityCanceled|escape:'html':'UTF-8'}</td>
              <td>{$product->quantityRefunded|escape:'html':'UTF-8'}</td>
              <td>
              {if $mollie_api_type == 'orders' && isset($lineActions[$product->id])}
                {assign var="actions" value=$lineActions[$product->id]}
                {if $actions.canShip || $actions.shippableQuantity > 0}
                <button type="button" class="btn btn-default btn-xs mollie-ship-btn" data-price="{$product->totalAmount->value|escape:'html':'UTF-8'}" data-orderline="{$product->id|escape:'html':'UTF-8'}" data-available-quantity="{$actions.shippableQuantity|escape:'html':'UTF-8'}" {if !$actions.canShip}disabled{/if}>
                  <i class="material-icons">local_shipping</i> {l s='Ship' mod='mollie'}
                </button>
                {/if}
                {if $actions.canCancel || $actions.cancelableQuantity > 0}
                <button type="button" class="btn btn-default btn-xs mollie-cancel-btn" data-orderline="{$product->id|escape:'html':'UTF-8'}" data-available-quantity="{$actions.cancelableQuantity|escape:'html':'UTF-8'}" {if !$actions.canCancel}disabled{/if}>
                  <i class="material-icons">cancel</i> {l s='Cancel' mod='mollie'}
                </button>
                {/if}
                {if $actions.canRefund || $actions.refundableQuantity > 0}
                <button type="button" class="btn btn-default btn-xs mollie-refund-btn" data-price="{$product->totalAmount->value|escape:'html':'UTF-8'}" data-unit-price="{$product->unitPrice->value|escape:'html':'UTF-8'}" data-orderline="{$product->id|escape:'html':'UTF-8'}" data-available-quantity="{$actions.refundableQuantity|escape:'html':'UTF-8'}" {if !$actions.canRefund}disabled{/if}>
                  <i class="material-icons">replay</i> {l s='Refund' mod='mollie'}
                </button>
                {/if}
              {/if}
              </td>
            </tr>
          {/if}

          {* Payments API: read-only line summary — refunds/captures are amount-based above. *}
          {if isset($product->description) && $mollie_api_type == 'payments'}
            <tr>
              <td><strong>{$product->quantity|escape:'html':'UTF-8'}x</strong> {$product->description|escape:'html':'UTF-8'}</td>
              <td>{$product->totalAmount->value|escape:'html':'UTF-8'}</td>
            </tr>
            {if $product@last && $shipping_amount > 0}
            <tr>
              <td><strong>{l s='Shipping' mod='mollie'}</strong></td>
              <td>{$shipping_amount|escape:'html':'UTF-8'}</td>
            </tr>
            {/if}
            {if $product@last}
              {foreach from=$discounts item=discount}
                <tr>
                  <td><strong>{l s='Discount' mod='mollie'}</strong> {$discount.name|escape:'html':'UTF-8'}</td>
                  <td>{$discount.amount|escape:'html':'UTF-8'}</td>
                </tr>
              {/foreach}
              {if $payment_fee}
                <tr>
                  <td><strong>{if $payment_fee < 0}{l s='Discount' mod='mollie'}{else}{l s='Payment fee' mod='mollie'}{/if}</strong></td>
                  <td>{$payment_fee|escape:'html':'UTF-8'}</td>
                </tr>
              {/if}
            {/if}
          {elseif isset($product->description)}
            <tr>
              <td><strong>{$product->quantity|escape:'html':'UTF-8'}x</strong> {$product->description|escape:'html':'UTF-8'}</td>
              <td>{$product->totalAmount->value|escape:'html':'UTF-8'}</td>
            </tr>
          {/if}
        {/foreach}
      </tbody>
    </table>
    {if $mollie_api_type == 'payments'}{include file="module:mollie/views/templates/hook/partials/payment_history.tpl"}{/if}
    {if $mollie_api_type == 'orders'}
      <div class="mollie-bulk-actions">
        <button type="button" class="btn btn-default" id="mollie-refund-all-orders" {if !$canRefundAny || ($isAuthorizablePayment && !$hasAnyShipment)}disabled{/if}>
          <i class="material-icons">replay</i> {l s='Refund all' mod='mollie'}
        </button>
        <button type="button" class="btn btn-default" id="mollie-ship-all" {if !$canShipAny}disabled{/if}>
          <i class="material-icons">local_shipping</i> {l s='Ship All' mod='mollie'}
        </button>
        <button type="button" class="btn btn-default" id="mollie-cancel-all" {if !$canCancelAny}disabled{/if}>
          <i class="material-icons">cancel</i> {l s='Cancel All' mod='mollie'}
        </button>
      </div>
      {if $isAuthorizablePayment && !$hasAnyShipment}
        <p class="help-block mt-1">{l s='Refund is available after the order has been shipped (fully or partially).' mod='mollie'}</p>
      {/if}
    {/if}
  </div>
</div>

{include file="module:mollie/views/templates/hook/partials/modal_refund.tpl"}
{include file="module:mollie/views/templates/hook/partials/modal_ship.tpl"}
{include file="module:mollie/views/templates/hook/partials/modal_capture.tpl"}
{include file="module:mollie/views/templates/hook/partials/modal_cancel.tpl"}
