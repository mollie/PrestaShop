export interface MollieConfig {
  mode: 'live' | 'test'
  apiKey: string
  isConnected: boolean
}

export interface AuthorizationState {
  config: MollieConfig
  loading: boolean
  error: string | null
}

// PrestaShop global variables types
export interface MollieAuthTranslations {
  mode: string;
  modeDescription: string;
  live: string;
  test: string;
  testApiKey: string;
  liveApiKey: string;
  apiKeyPlaceholder: string;
  apiKeySavedPlaceholder: string;
  apiKeyDescription: string;
  connect: string;
  connecting: string;
  connected: string;
  connectedSuccessfully: string;
  show: string;
  hide: string;
  whereApiKey: string;
  needHelp: string;
  getStarted: string;
  mollieDocumentation: string;
  paymentsQuestions: string;
  contactMollieSupport: string;
  integrationQuestions: string;
  contactModuleDeveloper: string;
  newToMollie: string;
  createAccount: string;
  apiConfiguration: string;
  selectModeDescription: string;
  connectionFailed: string;
  failedToLoadSettings: string;
  failedToSwitchEnvironment: string;
  switchEnvironment: string;
  confirmSwitchEnvironment: string;
  cancel: string;
  switchTo: string;
  multistoreRestrictedTitle: string;
  multistoreRestrictedMessage: string;
  testModeHint: string;
  copyTestToLiveOption: string;
  copyTestToLivePending: string;
  copyTestToLiveSuccess: string;
  copyTestToLiveError: string;
}

export interface MolliePaymentMethodsTranslations {
  // Main page
  paymentMethods: string;
  configurePaymentMethods: string;
  enabled: string;
  disabled: string;
  enabledPaymentMethods: string;
  disabledPaymentMethods: string;

  // Payment method card
  showSettings: string;
  hideSettings: string;
  active: string;
  inactive: string;
  notYetSupported: string;

  // Basic settings
  basicSettings: string;
  activateDeactivate: string;
  enablePaymentMethod: string;
  useEmbeddedCreditCardForm: string;
  enableMollieComponents: string;
  letCustomerSaveCreditCard: string;
  useOneClickPayments: string;
  paymentTitle: string;
  paymentTitlePlaceholder: string;

  // API Selection
  apiSelection: string;
  payments: string;
  orders: string;
  transactionDescription: string;
  transactionDescriptionPlaceholder: string;
  clickHere: string;
  paymentsApiRecommended: string;
  aboutDifferences: string;

  // Custom Logo
  useCustomLogo: string;
  uploadLogo: string;
  replaceLogo: string;
  logoUploadHelp: string;

  // Apple Pay Settings
  applePayDirectSettings: string;
  applePayTestModeLiveKeyMissing: string;
  applePayDirectProductPage: string;
  enableApplePayProductPages: string;
  applePayDirectProductPageInfo: string;
  applePayDirectCartPage: string;
  enableApplePayCartPages: string;
  applePayDirectCartPageInfo: string;
  applePayDirectButtonStyle: string;
  applePayButtonBlack: string;
  applePayButtonOutline: string;
  applePayButtonWhite: string;
  applePayDirectCertificateConflict: string;
  applePayExcludedCarriers: string;
  selectCarriersToExclude: string;
  applePayExcludedCarriersHelp: string;
  applePayAllCarriersExcludedWarning: string;
  ignore: string;

  // Payment Restrictions
  paymentRestrictions: string;
  acceptPaymentsFrom: string;
  allCountries: string;
  selectedCountries: string;
  specificCountries: string;
  acceptPaymentsFromSpecificCountries: string;
  selectCountriesAccept: string;
  excludePaymentsFromCountries: string;
  selectCountriesToExclude: string;
  excludeCustomerGroups: string;
  selectCustomerGroups: string;
  customerGroupsHelp: string;
  guest: string;
  customerGroup: string;

  // Payment Fees
  paymentFees: string;
  enablePaymentFee: string;
  paymentFeeType: string;
  fixedFee: string;
  fixedFeeTaxIncl: string;
  fixedFeeTaxExcl: string;
  percentageFee: string;
  percentageFeeLabel: string;
  combinedFee: string;
  noFee: string;
  paymentFeeTaxGroup: string;
  taxRulesGroupForFixedFee: string;
  maximumFee: string;
  minimumAmount: string;
  maximumAmount: string;
  minOrderAmount: string;
  maxOrderAmount: string;
  paymentFeeEmailHelp: string;
  paymentFeeCurrencyHelp: string;

  // Order Restrictions
  orderRestrictions: string;

  // Actions
  save: string;
  saving: string;
  discard: string;
  methodUnsavedChanges: string;
  allChangesSaved: string;
  loadingMethods: string;
  loadingError: string;
  saveSettings: string;

  // Transaction Description Help
  transactionDescriptionHelp: string;
  transactionDescriptionVariables: string;

  // Messages
  paymentMethodNotFound: string;
  settingsSavedSuccessfully: string;
  failedToSaveSettings: string;
  paymentMethodsOrderUpdated: string;
  failedToUpdateOrder: string;
  savingNewOrder: string;
  noPaymentMethods: string;
  paymentMethodsWillAppear: string;

  // Custom Logo Upload
  pleaseUploadJpgOrPng: string;
  fileSizeTooLarge: string;
  imageDimensionsTooLarge: string;
  failedToUploadLogo: string;
  invalidImageFile: string;
  uploading: string;
  customLogoPreview: string;
  logoUploadedSuccessfully: string;
  customLogo: string;
  remove: string;

  // Apple Pay Button Descriptions
  applePayButtonBlackDesc: string;
  applePayButtonOutlineDesc: string;
  applePayButtonWhiteDesc: string;

  // Select Placeholders
  selectOption: string;
  selectOptions: string;
  itemsSelected: string;

  // Drag and drop
  dragPaymentOptionsToReorder: string;

  // Voucher Category
  voucherCategory: string;
  voucherCategoryNone: string;
  voucherCategoryMeal: string;
  voucherCategoryGift: string;
  voucherCategoryEco: string;
  voucherCategoryAll: string;
  voucherCategoryHelp: string;
  bankTransferDueDays: string;
  bankTransferDueDaysHelp: string;
  klarnaNotice: string;
  vippsMobilePayCurrencyNotice: string;
  vippsMobilePayShopCurrencies: string;
  vippsMobilePayNoShopCurrency: string;

  // Info banner
  apiNotConfigured: string;
  apiNotConfiguredMessage: string;
  infoBannerText: string;
  mollieDashboard: string;

  // Capture Mode
  captureMode: string;
  automatic: string;
  manual: string;
  captureModeAutomatic: string;
  captureModeManual: string;
  autoCaptureOnStatus: string;
  autoCaptureStatuses: string;
  autoCaptureInfo: string;
  selectStatuses: string;

  // Multi-store restriction
  multistoreRestrictedTitle: string;
  multistoreRestrictedMessage: string;

  // Express Component
  expressButtonMasterOff: string;
  expressButtonTestMode: string;
  expressButtonCheckout: string;
  expressButtonCheckoutInfo: string;
  expressButtonCheckoutGooglePay: string;
  expressButtonCheckoutGooglePayInfo: string;
  expressPromoTitle: string;
  expressPromoText: string;
  expressPromoButton: string;
  expressPromoDismiss: string;
  expressBadge: string;
  expressBadgeGooglePay: string;
}

export interface MollieAdvancedSettingsTranslations {
  advancedSettings: string;
  subtitle: string;
  orderSettings: string;
  shippingSettings: string;
  errorDebugging: string;
  visualSettings: string;
  expressCheckout: string;
  expressCheckoutEnable: string;
  expressCheckoutInfo: string;
  expressCheckoutLiveOnly: string;
  expressPlacementCart: string;
  expressPlacementCheckout: string;
  expressPlacementPayment: string;
  expressPlacementCollectInfo: string;
  orderStatusMapping: string;
  orderStatusEmails: string;
  statusMappingSummary: string;
  emailStatusSummary: string;
  invoiceOption: string;
  confirmationEmail: string;
  autoShip: string;
  debugMode: string;
  logLevel: string;
  logoDisplay: string;
  translateMollie: string;
  cssPath: string;
  saveSuccess: string;
  saveError: string;
  apiNotConfigured: string;
  apiNotConfiguredMessage: string;
  selectOption: string;
  selectStatuses: string;
  enabled: string;
  disabled: string;
  invoiceDefaultExplanation: string;
  invoiceAuthorizedExplanation: string;
  invoiceShipmentExplanation: string;
  autoShipLabel: string;
  autoShipDescription: string;
  autoShipStatusesLabel: string;
  sendShipmentInfo: string;
  shipmentConfigInfo: string;
  carrierVariablesInfo: string;
  shippingNumber: string;
  trackingCode: string;
  billingPostcode: string;
  shippingCountryCode: string;
  shippingPostcode: string;
  languageCode: string;
  doNotAutoShip: string;
  noTrackingInfo: string;
  carrierUrl: string;
  customUrl: string;
  module: string;
  debugModeLabel: string;
  debugModeDescription: string;
  psAccountsOnboardingTitle: string;
  psAccountsOnboardingLabel: string;
  psAccountsOnboardingDescription: string;
  logLevelLabel: string;
  checkoutPreview: string;
  customCssPath: string;
  statusMappingInfo: string;
  molliePaymentStatus: string;
  prestashopOrderStatus: string;
  selectStatus: string;
  skipThisStatus: string;
  emailStatusInfo: string;
  sendEmailOnStatus: string;
  saving: string;
  saveSettings: string;
  loadError: string;
  multistoreRestrictedTitle: string;
  multistoreRestrictedMessage: string;
  unsavedChanges: string;
  allChangesSaved: string;
  discard: string;
  oneSettingChanged: string;
  settingsChanged: string;
}

// Extend global Window interface
declare global {
  interface Window {
    mollieAuthAjaxUrl: string;
    mollieAuthTranslations: MollieAuthTranslations;
    mollieAuthConfig?: { multistoreRestricted?: boolean };
    molliePaymentMethodsAjaxUrl: string;
    molliePaymentMethodsTranslations: MolliePaymentMethodsTranslations;
    mollieAdvancedSettingsUrl?: string;
    mollieAdvancedSettingsAjaxUrl: string;
    mollieAdvancedSettingsTranslations: MollieAdvancedSettingsTranslations;
    mollieAdvancedSettingsConfig?: { multistoreRestricted?: boolean };
  }
}