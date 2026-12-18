"use client"

import { useState, useRef, useEffect } from "react"
import { useStickyPinned } from "../../../shared/hooks/use-sticky-pinned"
import { Input } from "../../../shared/components/ui/input"
import { Label } from "../../../shared/components/ui/label"
import { Switch } from "../../../shared/components/ui/switch"
import { MultilingualInput } from "../../../shared/components/ui/multilingual-input"
import { CustomLogoUpload } from "../../../shared/components/ui/custom-logo-upload"
import { ApplePaySettings } from "../../../shared/components/ui/apple-pay-settings"
import { MultiSelect } from "../../../shared/components/ui/multi-select"
import { ChevronDown } from "lucide-react"
import { cn } from "../../../shared/lib/utils"
import type { PaymentMethod, Country, Carrier, CustomerGroup, Language } from "../../../services/PaymentMethodsApiService"
import { paymentMethodsApiService } from "../../../services/PaymentMethodsApiService"
import { usePaymentMethodsTranslations } from "../../../shared/hooks/use-payment-methods-translations"

const withAdvancedSettingsLink = (text: string) =>
  text.split(/\[1\](.*?)\[\/1\]/).map((part, index) =>
    index % 2 === 1
      ? <a key={index} href={window.mollieAdvancedSettingsUrl} className="underline hover:opacity-80" style={{ color: 'rgba(0, 64, 255, 1)' }}>{part}</a>
      : part
  )

interface PaymentMethodSettingsProps {
  method: PaymentMethod
  countries: Country[]
  carriers: Carrier[]
  showApplePayLiveKeyWarning?: boolean
  expressComponentEnabled?: boolean
  isTestMode?: boolean
  customerGroups: CustomerGroup[]
  languages: Language[]
  onlyPaymentsMethods: string[]
  onlyOrderMethods: string[]
  onUpdateSettings: (settings: Partial<PaymentMethod["settings"]>) => void
  onSaveSettings: () => void
  isDirty: boolean
  onDiscardSettings: () => void
  isSaving?: boolean
}

interface RadioSelectProps {
  value: string
  onValueChange: (value: string) => void
  options: { value: string; label: string }[]
  placeholder?: string
  className?: string
}

function RadioSelect({ value, onValueChange, options, placeholder, className }: RadioSelectProps) {
  const [isOpen, setIsOpen] = useState(false)
  const selectedOption = options.find((opt) => opt.value === value)
  const dropdownRef = useRef<HTMLDivElement>(null)

  useEffect(() => {
    function handleClickOutside(event: MouseEvent) {
      if (dropdownRef.current && !dropdownRef.current.contains(event.target as Node)) {
        setIsOpen(false)
      }
    }

    if (isOpen) {
      document.addEventListener('mousedown', handleClickOutside)
    }

    return () => {
      document.removeEventListener('mousedown', handleClickOutside)
    }
  }, [isOpen])

  return (
    <div ref={dropdownRef} className={cn("relative", className)}>
      <button
        type="button"
        onClick={() => setIsOpen(!isOpen)}
        className="w-full flex items-center justify-between px-4 py-3 text-sm border border-input bg-background hover:bg-gray-100 hover:text-foreground cursor-pointer rounded-md min-h-[44px]"
      >
        <span className={cn(selectedOption ? "text-foreground" : "text-muted-foreground")}>
          {selectedOption?.label || placeholder}
        </span>
        <ChevronDown className={cn("h-4 w-4 transition-transform", isOpen && "rotate-180")} />
      </button>

      {isOpen && (
        <div className="absolute z-[99999] w-full mt-1 bg-popover border border-border rounded-md shadow-lg animate-in fade-in slide-in-from-top-1 duration-150 ease-out">
          <div className="p-1">
            {options.map((option) => (
              <button
                key={option.value}
                type="button"
                onClick={() => {
                  onValueChange(option.value)
                  setIsOpen(false)
                }}
                className="w-full flex items-center gap-3 px-3 py-3 text-sm hover:bg-gray-100 hover:text-foreground cursor-pointer rounded-sm"
              >
                <div className="flex items-center justify-center w-4 h-4 shrink-0">
                  <div
                    className={cn(
                      "w-4 h-4 rounded-full border-2 flex items-center justify-center transition-colors",
                      value === option.value ? "border-blue-600 bg-blue-600" : "border-input",
                    )}
                  >
                    {value === option.value && <div className="w-2 h-2 rounded-full bg-white" />}
                  </div>
                </div>
                <span className="flex-1 text-left text-sm">{option.label}</span>
              </button>
            ))}
          </div>
        </div>
      )}
    </div>
  )
}

const footerButtonClass = "px-6 py-2 text-sm font-medium rounded-md transition-colors max-md:flex-1 disabled:opacity-50 disabled:cursor-not-allowed focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"

const EXPRESS_BUTTON_METHODS = ["applepay", "creditcard", "paypal"]

export function PaymentMethodSettings({ method, countries, carriers, showApplePayLiveKeyWarning = false, expressComponentEnabled = false, isTestMode = false, customerGroups, languages, onlyPaymentsMethods, onlyOrderMethods, onUpdateSettings, onSaveSettings, isDirty, onDiscardSettings, isSaving = false }: PaymentMethodSettingsProps) {
  const { t } = usePaymentMethodsTranslations()

  const forcePaymentsApi = onlyPaymentsMethods.includes(method.id)
  const forceOrdersApi = onlyOrderMethods.includes(method.id)
  const showExpressButton = EXPRESS_BUTTON_METHODS.includes(method.id)
  const expressButtonLabel = method.id === "creditcard" ? t('expressButtonCheckoutGooglePay') : t('expressButtonCheckout')
  const expressButtonInfo = method.id === "creditcard" ? t('expressButtonCheckoutGooglePayInfo') : t('expressButtonCheckoutInfo')
  const vippsMobilePayCurrencies = window.molliePaymentMethodsConfig?.vippsMobilePayCurrencies ?? []
  const [showRestrictions, setShowRestrictions] = useState(false)
  const [showFees, setShowFees] = useState(false)
  const [showOrderRestrictions, setShowOrderRestrictions] = useState(false)
  const [showApplePay, setShowApplePay] = useState(false)
  const [isCalculatingTax, setIsCalculatingTax] = useState(false)
  const [footerRef, footerPinned] = useStickyPinned<HTMLDivElement>()

  // Track last user-edited field to prevent circular updates
  const lastUserEditedFieldRef = useRef<'incl' | 'excl' | null>(null);
  const taxCalcTimeoutRef = useRef<NodeJS.Timeout | null>(null);
  // Bumped by every tax calculation and by Discard, so only the latest calculation may write its result
  const taxCalcTokenRef = useRef(0);

  const discardSettings = () => {
    lastUserEditedFieldRef.current = null;
    if (taxCalcTimeoutRef.current) clearTimeout(taxCalcTimeoutRef.current);
    taxCalcTokenRef.current += 1;
    onDiscardSettings();
  }

  // Tax calculation function - mirrors legacy validation.js:109-142
  const calculateTax = async (changedField: 'incl' | 'excl' | 'taxGroup') => {
    const { fixedFeeTaxIncl, fixedFeeTaxExcl, taxGroup } = method.settings.paymentFees;

    // Only calculate if we have values to work with
    if (!taxGroup || taxGroup === '0') return;
    if (!fixedFeeTaxIncl && !fixedFeeTaxExcl) return;

    setIsCalculatingTax(true);
    const token = ++taxCalcTokenRef.current;

    try {
      // When tax group changes, use whichever field has a value
      let taxInclToSend = '0';
      let taxExclToSend = '0';

      if (changedField === 'taxGroup') {
        // Use tax excl if it has value, otherwise use tax incl
        if (fixedFeeTaxExcl && fixedFeeTaxExcl !== '0') {
          taxExclToSend = fixedFeeTaxExcl;
        } else if (fixedFeeTaxIncl && fixedFeeTaxIncl !== '0') {
          taxInclToSend = fixedFeeTaxIncl;
        }
      } else {
        // User edited a specific field
        taxInclToSend = changedField === 'incl' ? fixedFeeTaxIncl : '0';
        taxExclToSend = changedField === 'excl' ? fixedFeeTaxExcl : '0';
      }

      const response = await paymentMethodsApiService.calculatePaymentFeeTax(
        taxInclToSend,
        taxExclToSend,
        taxGroup
      );

      if (token !== taxCalcTokenRef.current) return;

      if (!response.error && response.paymentFeeTaxIncl && response.paymentFeeTaxExcl) {
        onUpdateSettings({
          paymentFees: {
            ...method.settings.paymentFees,
            fixedFeeTaxIncl: response.paymentFeeTaxIncl,
            fixedFeeTaxExcl: response.paymentFeeTaxExcl
          }
        });
      }
    } catch (error) {
      console.error('Tax calculation failed:', error);
    } finally {
      setIsCalculatingTax(false);
    }
  }

  // Auto-select first tax rule group when payment fee type changes from 'none' to a fee type
  const previousTypeRef = useRef<string | null>(null);
  const hasInitializedRef = useRef(false);

  useEffect(() => {
    const { type, taxGroup } = method.settings.paymentFees;
    const taxRulesGroups = window.molliePaymentMethodsConfig?.taxRulesGroups || [];

    // Skip on initial mount
    if (!hasInitializedRef.current) {
      hasInitializedRef.current = true;
      previousTypeRef.current = type;
      return;
    }

    // Only auto-select when transitioning FROM 'none' TO a fee type, and no tax group is set
    if (previousTypeRef.current === 'none' && type !== 'none' && (!taxGroup || taxGroup === '0') && taxRulesGroups.length > 0) {
      const firstTaxGroup = taxRulesGroups[0].value;
      onUpdateSettings({
        paymentFees: { ...method.settings.paymentFees, taxGroup: firstTaxGroup },
      });
    }

    previousTypeRef.current = type;
  }, [method.settings.paymentFees.type]);

  // Automatic tax calculation when fixedFeeTaxIncl changes
  useEffect(() => {
    // Only auto-calculate if this was the last user-edited field
    if (lastUserEditedFieldRef.current !== 'incl') return;

    const { fixedFeeTaxIncl, taxGroup } = method.settings.paymentFees;

    // Skip if no value or no tax group selected
    if (!fixedFeeTaxIncl || !taxGroup || taxGroup === '0') return;
    if (isCalculatingTax) return;

    // Clear any existing timeout
    if (taxCalcTimeoutRef.current) {
      clearTimeout(taxCalcTimeoutRef.current);
    }

    // Debounce: wait 500ms after user stops typing
    taxCalcTimeoutRef.current = setTimeout(() => {
      calculateTax('incl');
    }, 500);

    return () => {
      if (taxCalcTimeoutRef.current) {
        clearTimeout(taxCalcTimeoutRef.current);
      }
    };
  }, [method.settings.paymentFees.fixedFeeTaxIncl]);

  // Automatic tax calculation when fixedFeeTaxExcl changes
  useEffect(() => {
    // Only auto-calculate if this was the last user-edited field
    if (lastUserEditedFieldRef.current !== 'excl') return;

    const { fixedFeeTaxExcl, taxGroup } = method.settings.paymentFees;

    // Skip if no value or no tax group selected
    if (!fixedFeeTaxExcl || !taxGroup || taxGroup === '0') return;
    if (isCalculatingTax) return;

    // Clear any existing timeout
    if (taxCalcTimeoutRef.current) {
      clearTimeout(taxCalcTimeoutRef.current);
    }

    // Debounce: wait 500ms after user stops typing
    taxCalcTimeoutRef.current = setTimeout(() => {
      calculateTax('excl');
    }, 500);

    return () => {
      if (taxCalcTimeoutRef.current) {
        clearTimeout(taxCalcTimeoutRef.current);
      }
    };
  }, [method.settings.paymentFees.fixedFeeTaxExcl]);

  return (
    <div className="space-y-6">
      {/* Basic Settings */}
      <div className="space-y-6">
        <h3 className="text-sm font-medium">{t('basicSettings')}</h3>
        <div className="grid grid-cols-2 gap-6">
          <div className="space-y-4">
            <div className="space-y-1">
              <Label className="text-sm font-medium">{t('activateDeactivate')}</Label>
              <div className="flex items-center gap-3">
                <p className="text-sm text-muted-foreground flex items-center h-6">{t('enablePaymentMethod')}</p>
                <Switch
                  data-testid={`payment-method-${method.id}-enabled-switch`}
                  checked={method.settings.enabled}
                  disabled={!method.supported}
                  onCheckedChange={(enabled: boolean) => onUpdateSettings({ enabled })}
                />
              </div>
            </div>

            {method.type === "card" && (
              <div className="space-y-1">
                <Label className="text-base font-semibold">{t('useEmbeddedCreditCardForm')}</Label>
                <div className="flex items-center gap-3">
                  <p className="text-sm text-muted-foreground flex items-center h-6">{t('enableMollieComponents')}</p>
                  <Switch
                    checked={method.settings.mollieComponents}
                    onCheckedChange={(mollieComponents: boolean) => onUpdateSettings({ mollieComponents })}
                  />
                </div>
              </div>
            )}

            {method.id === "voucher" && (
              <div>
                <Label htmlFor="voucher-category" className="text-sm font-medium">
                  {t('voucherCategory')}
                </Label>
                <RadioSelect
                  value={method.settings.voucherCategory || 'none'}
                  onValueChange={(voucherCategory: string) => onUpdateSettings({ voucherCategory: voucherCategory as "none" | "meal" | "gift" | "eco" | "all" })}
                  options={[
                    { value: "none", label: t('voucherCategoryNone') },
                    { value: "meal", label: t('voucherCategoryMeal') },
                    { value: "gift", label: t('voucherCategoryGift') },
                    { value: "eco", label: t('voucherCategoryEco') },
                    { value: "all", label: t('voucherCategoryAll') },
                  ]}
                  placeholder={t('voucherCategoryNone')}
                  className="mt-1"
                />
                <p className="text-xs text-muted-foreground mt-1">
                  {t('voucherCategoryHelp')}
                </p>
              </div>
            )}

            {method.id === "banktransfer" && (
              <div>
                <Label htmlFor="bank-transfer-due-days" className="text-sm font-medium">
                  {t('bankTransferDueDays')}
                </Label>
                <Input
                  id="bank-transfer-due-days"
                  type="number"
                  min={1}
                  max={90}
                  placeholder="14"
                  className="mt-1"
                  value={method.settings.bankTransferDueDays || '14'}
                  onChange={(e) => onUpdateSettings({ bankTransferDueDays: e.target.value })}
                />
                <p className="text-xs text-muted-foreground mt-1">
                  {t('bankTransferDueDaysHelp')}
                </p>
              </div>
            )}
          </div>

          <div className="space-y-4">
            <div>
              <Label htmlFor="payment-title" className="text-sm font-medium">
                {t('paymentTitle')}
              </Label>
              <MultilingualInput
                id="payment-title"
                placeholder={t('paymentTitlePlaceholder')}
                value={method.settings.title}
                languages={languages}
                onChange={(value) => onUpdateSettings({ title: value })}
                className="mt-1"
              />
            </div>

            {method.type === "card" && (
              <div className="space-y-1">
                <Label className="text-base font-semibold">
                  {t('letCustomerSaveCreditCard')}
                </Label>
                <div className="flex items-center gap-3">
                  <p className="text-sm text-muted-foreground flex items-center h-6">{t('useOneClickPayments')}</p>
                  <Switch
                    checked={method.settings.oneClickPayments}
                    onCheckedChange={(oneClickPayments: boolean) => onUpdateSettings({ oneClickPayments })}
                  />
                </div>
              </div>
            )}

            {method.type === "card" && (
              <div className="space-y-1">
                <CustomLogoUpload
                  value={method.settings.useCustomLogo}
                  logoUrl={method.settings.customLogoUrl}
                  onValueChange={(useCustomLogo: boolean) => onUpdateSettings({ useCustomLogo })}
                  onLogoChange={(customLogoUrl: string | null) => onUpdateSettings({ customLogoUrl })}
                />
              </div>
            )}
          </div>
        </div>
      </div>

      {/* API Selection and Transaction Description */}
      <div className="grid grid-cols-2 gap-6">
        <div>
          <div className="text-base font-semibold mb-0">{t('apiSelection')}</div>
          <div className="flex border border-input rounded-md w-full mt-1 overflow-hidden">
            {!forceOrdersApi && (
              <button
                onClick={() => onUpdateSettings({ apiSelection: "payments" })}
                className={cn(
                  "flex-1 px-4 h-9 text-sm font-medium transition-colors cursor-pointer border-r border-input last:border-r-0 flex items-center justify-center",
                  method.settings.apiSelection === "payments"
                    ? "text-white bg-blue-600"
                    : "text-muted-foreground hover:text-foreground bg-background hover:bg-accent",
                )}
              >
                {t('payments')}
              </button>
            )}
            {!forcePaymentsApi && (
              <button
                onClick={() => onUpdateSettings({ apiSelection: "orders" })}
                className={cn(
                  "flex-1 px-4 h-9 text-sm font-medium transition-colors cursor-pointer flex items-center justify-center",
                  method.settings.apiSelection === "orders"
                    ? "text-white bg-blue-600"
                    : "text-muted-foreground hover:text-foreground bg-background hover:bg-accent",
                )}
              >
                {t('orders')}
              </button>
            )}
          </div>
          {!forcePaymentsApi && !forceOrdersApi && (
            <p className="text-xs text-muted-foreground mt-2">
              {t('paymentsApiRecommended')} {' '}
              <a
                href="https://docs.mollie.com/reference/payments-api"
                target="_blank"
                rel="noopener noreferrer"
                className="text-blue-600 underline decoration-1 underline-offset-2 cursor-pointer hover:text-blue-700"
              >
                {t('clickHere')}
              </a>
              <span className="text-muted-foreground"> {t('aboutDifferences')}</span>
            </p>
          )}
        </div>

        <div>
          <Label htmlFor="transaction-description" className="text-base font-semibold">
            {t('transactionDescription')}
          </Label>
          <Input
            id="transaction-description"
            placeholder={t('transactionDescriptionPlaceholder')}
            value={method.settings.transactionDescription}
            onChange={(e) => onUpdateSettings({ transactionDescription: e.target.value })}
            className="mt-1"
          />
          <p className="text-xs text-muted-foreground mt-2">
            {t('transactionDescriptionHelp')}
          </p>
          <p className="text-xs text-muted-foreground mt-1 font-mono">
            {t('transactionDescriptionVariables')}
          </p>
        </div>
      </div>

      {/* Capture Mode - only for eligible methods using Payments API */}
      {(method.settings.isManualCaptureEligible || method.settings.isManualCaptureOnly) && method.settings.apiSelection === 'payments' && (
        <div className="space-y-4">
          <div>
            <div className="text-base font-semibold mb-0">{t('captureMode')}</div>
            {!method.settings.isManualCaptureOnly && (
              <div className="flex border border-input rounded-md w-full mt-1 overflow-hidden">
                <button
                  onClick={() => onUpdateSettings({ captureMode: 'automatic' })}
                  className={cn(
                    "flex-1 px-4 h-9 text-sm font-medium transition-colors cursor-pointer border-r border-input last:border-r-0 flex items-center justify-center",
                    (method.settings.captureMode ?? 'automatic') === 'automatic'
                      ? "text-white bg-blue-600"
                      : "text-muted-foreground hover:text-foreground bg-background hover:bg-accent",
                  )}
                >
                  {t('automatic')}
                </button>
                <button
                  onClick={() => onUpdateSettings({ captureMode: 'manual' })}
                  className={cn(
                    "flex-1 px-4 h-9 text-sm font-medium transition-colors cursor-pointer flex items-center justify-center",
                    method.settings.captureMode === 'manual'
                      ? "text-white bg-blue-600"
                      : "text-muted-foreground hover:text-foreground bg-background hover:bg-accent",
                  )}
                >
                  {t('manual')}
                </button>
              </div>
            )}
            <p className="text-xs text-muted-foreground mt-2">
              {method.settings.captureMode === 'manual' ? t('captureModeManual') : t('captureModeAutomatic')}
            </p>
          </div>

          {/* Auto-capture settings - only when manual mode */}
          {method.settings.captureMode === 'manual' && (
            <div className="border rounded-lg p-4 space-y-4 bg-gray-50/50 animate-in slide-in-from-top-1 fade-in duration-200 ease-out">
              <div className="flex items-center justify-between">
                <div>
                  <Label className="text-sm font-medium">{t('autoCaptureOnStatus')}</Label>
                </div>
                <Switch
                  checked={method.settings.autoCapture?.enabled ?? false}
                  onCheckedChange={(enabled: boolean) => onUpdateSettings({
                    autoCapture: {
                      ...method.settings.autoCapture,
                      enabled,
                      statuses: method.settings.autoCapture?.statuses ?? [],
                    }
                  })}
                />
              </div>

              {method.settings.autoCapture?.enabled && (
                <div className="animate-in slide-in-from-top-1 fade-in duration-200 ease-out">
                  <Label className="text-sm font-medium">{t('autoCaptureStatuses')}</Label>
                  <MultiSelect
                    value={method.settings.autoCapture?.statuses ?? []}
                    onValueChange={(statuses: string[]) => onUpdateSettings({
                      autoCapture: {
                        ...method.settings.autoCapture,
                        enabled: method.settings.autoCapture?.enabled ?? false,
                        statuses,
                      }
                    })}
                    options={(window.molliePaymentMethodsConfig?.orderStatuses ?? []).map((status) => ({
                      value: status.id,
                      label: status.name,
                    }))}
                    placeholder={t('selectStatuses')}
                    className="mt-1"
                  />
                  <p className="text-xs text-muted-foreground mt-2">
                    {t('autoCaptureInfo')}
                  </p>
                </div>
              )}
            </div>
          )}
        </div>
      )}

      {/* Collapsible Sections */}
      {/* Klarna informational notice - only shown for non-capture-eligible Klarna or when using Orders API */}
      {method.id === 'klarna' && !method.settings.isManualCaptureEligible && (
        <div className="border-l-4 border-yellow-400 bg-yellow-50 p-4 rounded mt-4">
          <p className="text-sm text-yellow-900">
            {t('klarnaNotice')}
          </p>
        </div>
      )}
      {(method.id === 'vipps' || method.id === 'mobilepay') && (
        <div className="border-l-4 border-yellow-400 bg-yellow-50 p-4 rounded mt-4">
          <p className="text-sm text-yellow-900">
            {t('vippsMobilePayCurrencyNotice', method.name)}
          </p>
          {vippsMobilePayCurrencies.length > 0 ? (
            <p className="text-sm text-yellow-900 mt-2">
              {t('vippsMobilePayShopCurrencies', vippsMobilePayCurrencies.join(', '))}
            </p>
          ) : (
            <p className="text-sm text-red-800 mt-2">
              {t('vippsMobilePayNoShopCurrency', method.name)}
            </p>
          )}
        </div>
      )}
      <div className="space-y-4">
        {/* Express checkout button - Apple Pay, Card (Google Pay) and PayPal only */}
        {showExpressButton && (
          <div className="border rounded-lg overflow-hidden transition-shadow hover:shadow-sm">
            <div className="p-4 grid grid-cols-[auto_auto_1fr] items-center gap-x-3 gap-y-1">
              <Label className={cn("text-sm font-medium col-span-3", !expressComponentEnabled && "opacity-50")}>{expressButtonLabel}</Label>
              <p className={cn("text-sm text-muted-foreground", !expressComponentEnabled && "opacity-50")}>{withAdvancedSettingsLink(expressButtonInfo)}</p>
              <Switch
                data-testid={`payment-method-${method.id}-express-switch`}
                checked={method.settings.expressButton ?? false}
                disabled={!expressComponentEnabled}
                onCheckedChange={(expressButton: boolean) => onUpdateSettings({ expressButton })}
              />
              {!expressComponentEnabled && (
                <p className="text-xs text-gray-400 col-span-3">{withAdvancedSettingsLink(t('expressButtonMasterOff'))}</p>
              )}
              {isTestMode && (
                <p data-testid={`payment-method-${method.id}-express-test-mode`} className="text-xs text-gray-400 col-span-3">{t('expressButtonTestMode')}</p>
              )}
            </div>
          </div>
        )}

        {/* Apple Pay Settings - Only for Apple Pay */}
        {method.id === "applepay" && method.settings.applePaySettings && (
          <div className="border rounded-lg overflow-hidden transition-shadow hover:shadow-sm">
            <button
              data-testid="payment-method-applepay-direct-settings-toggle"
              onClick={() => setShowApplePay(!showApplePay)}
              className="w-full flex items-center justify-between p-4 text-left cursor-pointer"
            >
              <span className="font-medium">{t('applePayDirectSettings')}</span>
              <ChevronDown
                className={cn("h-4 w-4 transition-transform duration-200", showApplePay && "rotate-180")}
              />
            </button>
            {showApplePay && method.settings.applePaySettings && (
              <div className="p-4 border-t space-y-4 animate-in slide-in-from-top-1 fade-in duration-200 ease-out">
                <ApplePaySettings
                  settings={method.settings.applePaySettings}
                  carriers={carriers}
                  showLiveKeyWarning={showApplePayLiveKeyWarning}
                  onUpdateSettings={(applePaySettings) => onUpdateSettings({
                    applePaySettings: {
                      ...method.settings.applePaySettings,
                      ...applePaySettings
                    }
                  })}
                />
              </div>
            )}
          </div>
        )}

        {/* Payment Restrictions */}
        <div className="border rounded-lg overflow-hidden transition-shadow hover:shadow-sm">
          <button
            onClick={() => setShowRestrictions(!showRestrictions)}
            className="w-full flex items-center justify-between p-4 text-left cursor-pointer"
          >
            <span className="font-medium">{t('paymentRestrictions')}</span>
            <ChevronDown
              className={cn("h-4 w-4 transition-transform duration-200", showRestrictions && "rotate-180")}
            />
          </button>
          {showRestrictions && (
            <div className="p-4 border-t space-y-4 animate-in slide-in-from-top-1 fade-in duration-200 ease-out">
              {/* Accept payments from dropdown */}
              <div>
                <Label className="text-sm font-medium">{t('acceptPaymentsFrom')}</Label>
                <RadioSelect
                  value={method.settings.paymentRestrictions.acceptFrom}
                  onValueChange={(value: string) => onUpdateSettings({
                    paymentRestrictions: {
                      ...method.settings.paymentRestrictions,
                      acceptFrom: value
                    }
                  })}
                  options={[
                    { value: "all", label: t('allCountries') },
                    { value: "selected", label: t('selectedCountries') },
                  ]}
                  placeholder={t('allCountries')}
                  className="mt-1"
                />
              </div>

              {/* Accept payments from specific countries - only show when "selected" is chosen */}
              {method.settings.paymentRestrictions.acceptFrom === 'selected' && (
                <div>
                  <Label className="text-sm font-medium">{t('acceptPaymentsFromSpecificCountries')}</Label>
                  <MultiSelect
                    value={method.settings.paymentRestrictions.selectedCountries || []}
                    onValueChange={(value: string[]) => onUpdateSettings({
                      paymentRestrictions: {
                        ...method.settings.paymentRestrictions,
                        selectedCountries: value
                      }
                    })}
                    options={countries.map(country => ({
                      value: country.id.toString(),
                      label: country.name
                    }))}
                    placeholder={t('selectCountriesAccept')}
                    className="mt-1"
                  />
                </div>
              )}

              {/* Exclude payments from specific countries */}
              <div>
                <Label className="text-sm font-medium">{t('excludePaymentsFromCountries')}</Label>
                <MultiSelect
                  value={method.settings.paymentRestrictions.excludeCountries}
                  onValueChange={(value: string[]) => onUpdateSettings({
                    paymentRestrictions: {
                      ...method.settings.paymentRestrictions,
                      excludeCountries: value
                    }
                  })}
                  options={countries.map(country => ({
                    value: country.id.toString(),
                    label: country.name
                  }))}
                  placeholder={t('selectCountriesToExclude')}
                  className="mt-1"
                />
              </div>

              {/* Exclude customer groups */}
              <div>
                <Label className="text-sm font-medium">{t('excludeCustomerGroups')}</Label>
                <MultiSelect
                  value={method.settings.paymentRestrictions.excludeCustomerGroups}
                  onValueChange={(value: string[]) => onUpdateSettings({
                    paymentRestrictions: {
                      ...method.settings.paymentRestrictions,
                      excludeCustomerGroups: value
                    }
                  })}
                    options={customerGroups.map(group => ({
                      value: group.value,
                      label: group.label
                    }))}
                  placeholder={t('selectCustomerGroups')}
                  className="mt-1"
                />
                <p className="text-xs text-muted-foreground mt-1">{t('customerGroupsHelp')}</p>
              </div>
            </div>
          )}
        </div>

        {/* Payment Fees */}
        <div className="border rounded-lg overflow-hidden transition-shadow hover:shadow-sm">
          <button
            onClick={() => setShowFees(!showFees)}
            className="w-full flex items-center justify-between p-4 text-left cursor-pointer"
          >
            <span className="font-medium">{t('paymentFees')}</span>
            <ChevronDown className={cn("h-4 w-4 transition-transform duration-200", showFees && "rotate-180")} />
          </button>
          {showFees && (
            <div className="p-4 border-t space-y-4 animate-in slide-in-from-top-1 fade-in duration-200 ease-out">
              {/* Payment Fee Type */}
              <div>
                <Label className="text-sm font-medium">{t('paymentFeeType')}</Label>
                <RadioSelect
                  value={method.settings.paymentFees.type}
                  onValueChange={(type: string) =>
                    onUpdateSettings({
                      paymentFees: {
                        ...method.settings.paymentFees,
                        type: type as "none" | "fixed" | "percentage" | "combined",
                        enabled: type !== 'none'
                      },
                    })
                  }
                  options={[
                    { value: "none", label: t('noFee') },
                    { value: "fixed", label: t('fixedFee') },
                    { value: "percentage", label: t('percentageFee') },
                    { value: "combined", label: t('combinedFee') },
                  ]}
                  placeholder={t('noFee')}
                  className="mt-1"
                />
                <p className="text-xs text-muted-foreground mt-1">
                  {t('paymentFeeEmailHelp')}
                </p>
                {method.settings.paymentFees.type !== 'none' && (
                  <p className="text-xs text-muted-foreground mt-1">
                    {t('paymentFeeCurrencyHelp')}
                  </p>
                )}
              </div>

              {/* Fixed Fee Fields - Show for: fixed, combined */}
              {(method.settings.paymentFees.type === 'fixed' || method.settings.paymentFees.type === 'combined') && (
                <>
                  <div>
                    <Label className="text-sm font-medium">{t('fixedFeeTaxIncl')}</Label>
                    <Input
                      type="number"
                      step="0.01"
                      placeholder="0.00"
                      className="mt-1"
                      value={method.settings.paymentFees.fixedFeeTaxIncl}
                      onChange={(e) => {
                        lastUserEditedFieldRef.current = 'incl';
                        onUpdateSettings({
                          paymentFees: { ...method.settings.paymentFees, fixedFeeTaxIncl: e.target.value },
                        });
                      }}
                      onBlur={() => calculateTax('incl')}
                      disabled={isCalculatingTax}
                    />
                  </div>
                  <div>
                    <Label className="text-sm font-medium">{t('fixedFeeTaxExcl')}</Label>
                    <Input
                      type="number"
                      step="0.01"
                      placeholder="0.00"
                      className="mt-1"
                      value={method.settings.paymentFees.fixedFeeTaxExcl}
                      onChange={(e) => {
                        lastUserEditedFieldRef.current = 'excl';
                        onUpdateSettings({
                          paymentFees: { ...method.settings.paymentFees, fixedFeeTaxExcl: e.target.value },
                        });
                      }}
                      onBlur={() => calculateTax('excl')}
                      disabled={isCalculatingTax}
                    />
                  </div>
                </>
              )}

              {/* Tax Rules Group - Show for: fixed, percentage, combined (hide only for 'none') */}
              {method.settings.paymentFees.type !== 'none' && (
                <div>
                  <Label className="text-sm font-medium">{t('taxRulesGroupForFixedFee')}</Label>
                  <RadioSelect
                    value={method.settings.paymentFees.taxGroup}
                    onValueChange={async (taxGroup: string) => {
                      onUpdateSettings({
                        paymentFees: { ...method.settings.paymentFees, taxGroup },
                      });

                      // Recalculate tax incl from tax excl when tax group changes (mirrors legacy payment_methods.js:81-107)
                      const { fixedFeeTaxExcl } = method.settings.paymentFees;

                      if (fixedFeeTaxExcl && fixedFeeTaxExcl !== '0' && taxGroup && taxGroup !== '0') {
                        const token = ++taxCalcTokenRef.current;
                        try {
                          const response = await paymentMethodsApiService.calculatePaymentFeeTax(
                            '0', // Send 0 for tax incl to force calculation from tax excl
                            fixedFeeTaxExcl,
                            taxGroup
                          );

                          if (token !== taxCalcTokenRef.current) return;

                          if (!response.error && response.paymentFeeTaxIncl && response.paymentFeeTaxExcl) {
                            onUpdateSettings({
                              paymentFees: {
                                ...method.settings.paymentFees,
                                taxGroup,
                                fixedFeeTaxIncl: response.paymentFeeTaxIncl,
                                fixedFeeTaxExcl: response.paymentFeeTaxExcl
                              }
                            });
                          }
                        } catch (error) {
                          console.error('Tax calculation failed:', error);
                        }
                      }
                    }}
                    options={window.molliePaymentMethodsConfig?.taxRulesGroups?.map((group: { value: string; label: string }) => ({
                      value: group.value,
                      label: group.label
                    })) || []}
                    placeholder={t('paymentFeeTaxGroup')}
                    className="mt-1"
                  />
                </div>
              )}

              {/* Percentage Fields - Show for: percentage, combined */}
              {(method.settings.paymentFees.type === 'percentage' || method.settings.paymentFees.type === 'combined') && (
                <>
                  <div>
                    <Label className="text-sm font-medium">{t('percentageFeeLabel')}</Label>
                    <Input
                      type="number"
                      step="0.01"
                      placeholder="0.00"
                      className="mt-1"
                      value={method.settings.paymentFees.percentageFee}
                      onChange={(e) =>
                        onUpdateSettings({
                          paymentFees: { ...method.settings.paymentFees, percentageFee: e.target.value },
                        })
                      }
                    />
                  </div>
                  <div>
                    <Label className="text-sm font-medium">{t('maximumFee')}</Label>
                    <Input
                      type="number"
                      step="0.01"
                      placeholder="0.00"
                      className="mt-1"
                      value={method.settings.paymentFees.maxFeeCap}
                      onChange={(e) =>
                        onUpdateSettings({
                          paymentFees: { ...method.settings.paymentFees, maxFeeCap: e.target.value },
                        })
                      }
                    />
                  </div>
                </>
              )}
            </div>
          )}
        </div>

        {/* Order Restrictions */}
        <div className="border rounded-lg overflow-hidden transition-shadow hover:shadow-sm">
          <button
            onClick={() => setShowOrderRestrictions(!showOrderRestrictions)}
            className="w-full flex items-center justify-between p-4 text-left cursor-pointer"
          >
            <span className="font-medium">{t('orderRestrictions')}</span>
            <ChevronDown
              className={cn("h-4 w-4 transition-transform duration-200", showOrderRestrictions && "rotate-180")}
            />
          </button>
          {showOrderRestrictions && (
            <div className="p-4 border-t space-y-4 animate-in slide-in-from-top-1 fade-in duration-200 ease-out">
              <div className="grid grid-cols-2 gap-4">
                <div>
                  <Label className="text-sm font-medium">{t('minimumAmount')}</Label>
                  <Input
                    type="number"
                    min="0"
                    max={method.settings.orderRestrictions.apiMaxAmount ? parseFloat(method.settings.orderRestrictions.apiMaxAmount) : undefined}
                    step="0.01"
                    placeholder={method.settings.orderRestrictions.apiMinAmount || '0.00'}
                    className="mt-1"
                    value={method.settings.orderRestrictions.minAmount || ''}
                    onChange={(e) => {
                      const value = e.target.value;

                      if (value) {
                        const numValue = parseFloat(value);

                        // Cannot be negative
                        if (numValue < 0) return;

                        // Cannot exceed API max
                        const apiMax = method.settings.orderRestrictions.apiMaxAmount ? parseFloat(method.settings.orderRestrictions.apiMaxAmount) : null;
                        if (apiMax !== null && numValue > apiMax) return;
                      }

                      onUpdateSettings({
                        orderRestrictions: { ...method.settings.orderRestrictions, minAmount: value },
                      });
                    }}
                  />
                  {method.settings.orderRestrictions.apiMinAmount && (
                    <p className="text-xs text-muted-foreground mt-1">
                      {t('minOrderAmount')}: {method.settings.orderRestrictions.apiMinAmount} {method.settings.orderRestrictions.currency || ''}
                    </p>
                  )}
                </div>
                <div>
                  <Label className="text-sm font-medium">{t('maximumAmount')}</Label>
                  <Input
                    type="number"
                    min={method.settings.orderRestrictions.apiMinAmount ? parseFloat(method.settings.orderRestrictions.apiMinAmount) : 0}
                    max={method.settings.orderRestrictions.apiMaxAmount ? parseFloat(method.settings.orderRestrictions.apiMaxAmount) : undefined}
                    step="0.01"
                    placeholder={method.settings.orderRestrictions.apiMaxAmount || '0.00'}
                    className="mt-1"
                    value={method.settings.orderRestrictions.maxAmount || ''}
                    onChange={(e) => {
                      const value = e.target.value;

                      if (value) {
                        const numValue = parseFloat(value);

                        // Cannot be less than API min
                        const apiMin = method.settings.orderRestrictions.apiMinAmount ? parseFloat(method.settings.orderRestrictions.apiMinAmount) : 0;
                        if (numValue < apiMin) return;

                        // Cannot exceed API max
                        const apiMax = method.settings.orderRestrictions.apiMaxAmount ? parseFloat(method.settings.orderRestrictions.apiMaxAmount) : null;
                        if (apiMax !== null && numValue > apiMax) return;
                      }

                      onUpdateSettings({
                        orderRestrictions: { ...method.settings.orderRestrictions, maxAmount: value },
                      });
                    }}
                  />
                  {method.settings.orderRestrictions.apiMaxAmount && (
                    <p className="text-xs text-muted-foreground mt-1">
                      {t('maxOrderAmount')}: {method.settings.orderRestrictions.apiMaxAmount} {method.settings.orderRestrictions.currency || ''}
                    </p>
                  )}
                </div>
              </div>
            </div>
          )}
        </div>
      </div>

      {/* Save Button */}
      <div
        ref={footerRef}
        data-pinned={footerPinned}
        className={cn(
          // Bleeds over the card padding (p-4 inside the card's py-6) so at rest it closes the card
          "sticky -bottom-px z-10 -mx-4 -mb-10 px-4 py-3 bg-card border-t transition-shadow duration-200 ease-out",
          "flex items-center justify-between gap-4 max-md:flex-col max-md:items-stretch max-md:gap-2.5",
          footerPinned ? "shadow-[0_-6px_16px_-6px_rgba(15,23,42,0.18)]" : "rounded-b-[calc(var(--radius)+3px)]",
        )}
      >
        <div data-testid={`payment-method-${method.id}-save-status`} className="flex items-center gap-2 text-sm text-slate-500">
          <span className={cn("size-2 shrink-0 rounded-full", isDirty ? "bg-amber-500 ring-3 ring-amber-500/20" : "bg-slate-400")} />
          {isDirty
            ? <span className="font-semibold text-slate-800">{t('methodUnsavedChanges', method.name)}</span>
            : <span>{t('allChangesSaved')}</span>}
        </div>
        <div className="flex items-center gap-3">
          <button
            data-testid={`payment-method-${method.id}-discard`}
            onClick={discardSettings}
            disabled={isSaving || !isDirty}
            className={cn(
              footerButtonClass,
              "bg-white text-gray-700 ring-1 ring-inset ring-gray-300 hover:bg-gray-50",
            )}
          >
            {t('discard')}
          </button>
          <button
            data-testid={`payment-method-${method.id}-save`}
            onClick={onSaveSettings}
            disabled={isSaving || !isDirty}
            className={cn(
              footerButtonClass,
              "bg-blue-600 text-white hover:bg-blue-700",
              isSaving && "bg-blue-500"
            )}
          >
            {isSaving ? t('saving') : t('save')}
          </button>
        </div>
      </div>
    </div>
  )
}
