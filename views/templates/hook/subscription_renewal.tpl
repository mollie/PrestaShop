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
<div id="mollie-subscription-renewal">
  {if $mollieRenewalProblem == 'address'}
    <div class="alert alert-warning" role="alert">
      {l s='Your subscription cannot be delivered to the selected address. Please choose another delivery address.' mod='mollie'}
    </div>
  {elseif $mollieRenewalProblem == 'setup'}
    <div class="alert alert-warning" role="alert">
      {l s='This subscription cannot be ordered at the moment. Please contact the shop.' mod='mollie'}
    </div>
  {elseif $mollieRenewalInterval}
    <div class="alert alert-info" role="status">
      <p><strong>{l s='Subscription renewal' mod='mollie'}</strong></p>
      <p>
        {if $mollieRenewalInterval == '1 day'}
          {l s='From %date%, %amount% will be charged every day, delivery included.' sprintf=['%date%' => $mollieRenewalStartDate, '%amount%' => $mollieRenewalAmount] mod='mollie'}
        {elseif $mollieRenewalInterval == '1 week'}
          {l s='From %date%, %amount% will be charged every week, delivery included.' sprintf=['%date%' => $mollieRenewalStartDate, '%amount%' => $mollieRenewalAmount] mod='mollie'}
        {elseif $mollieRenewalInterval == '1 month'}
          {l s='From %date%, %amount% will be charged every month, delivery included.' sprintf=['%date%' => $mollieRenewalStartDate, '%amount%' => $mollieRenewalAmount] mod='mollie'}
        {elseif $mollieRenewalInterval == '3 months'}
          {l s='From %date%, %amount% will be charged every 3 months, delivery included.' sprintf=['%date%' => $mollieRenewalStartDate, '%amount%' => $mollieRenewalAmount] mod='mollie'}
        {elseif $mollieRenewalInterval == '6 months'}
          {l s='From %date%, %amount% will be charged every 6 months, delivery included.' sprintf=['%date%' => $mollieRenewalStartDate, '%amount%' => $mollieRenewalAmount] mod='mollie'}
        {elseif $mollieRenewalInterval == '12 months'}
          {l s='From %date%, %amount% will be charged every year, delivery included.' sprintf=['%date%' => $mollieRenewalStartDate, '%amount%' => $mollieRenewalAmount] mod='mollie'}
        {/if}
      </p>
      <p>{l s='You can cancel the subscription at any time in your account.' mod='mollie'}</p>
    </div>
  {/if}
</div>
