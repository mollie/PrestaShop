"use client"

import type React from "react"
import { useState, useRef, useEffect } from "react"
import { useStickyPinned } from "../../shared/hooks/use-sticky-pinned"
import { AlertCircle } from "lucide-react"
import "./advanced-settings.css"
import { advancedSettingsApiService, type CarrierData, type ExpressPlacements, type SaveCarrierData, type StatusMapping } from "../../services/AdvancedSettingsApiService"
import { AdvancedSettingsSkeleton } from "./components/advanced-settings-skeleton"
import { CollapsibleSection } from "./components/collapsible-section"
import { useAdvancedSettingsTranslations } from "../../shared/hooks/use-advanced-settings-translations"
import { MultistoreRestrictionNotice } from "../../shared/components/ui/multistore-restriction-notice"

const ChevronDown = ({ className }: { className?: string }) => (
  <svg
    xmlns="http://www.w3.org/2000/svg"
    width="16"
    height="16"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    strokeWidth="2"
    strokeLinecap="round"
    strokeLinejoin="round"
    className={className}
  >
    <polyline points="6 9 12 15 18 9"></polyline>
  </svg>
)

const SKIP_STATUS_ID = '0'

function cn(...classes: (string | boolean | undefined)[]) {
  return classes.filter(Boolean).join(" ")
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
  const [search, setSearch] = useState("")
  const [dropdownPosition, setDropdownPosition] = useState<'bottom' | 'top'>('bottom')
  const selectedOption = options.find((opt) => opt.value === value)
  const dropdownRef = useRef<HTMLDivElement>(null)
  const buttonRef = useRef<HTMLButtonElement>(null)
  const searchInputRef = useRef<HTMLInputElement>(null)

  const filteredOptions = search
    ? options.filter((opt) => opt.label.toLowerCase().includes(search.toLowerCase()))
    : options

  useEffect(() => {
    function handleClickOutside(event: MouseEvent) {
      if (dropdownRef.current && !dropdownRef.current.contains(event.target as Node)) {
        setIsOpen(false)
        setSearch("")
      }
    }

    if (isOpen) {
      document.addEventListener('mousedown', handleClickOutside)
      setTimeout(() => searchInputRef.current?.focus(), 50)
    }

    return () => {
      document.removeEventListener('mousedown', handleClickOutside)
    }
  }, [isOpen])

  useEffect(() => {
    if (isOpen && buttonRef.current) {
      const rect = buttonRef.current.getBoundingClientRect()
      const spaceBelow = window.innerHeight - rect.bottom
      const dropdownHeight = 300

      if (spaceBelow < dropdownHeight && rect.top > dropdownHeight) {
        setDropdownPosition('top')
      } else {
        setDropdownPosition('bottom')
      }
    }
  }, [isOpen])

  return (
    <div ref={dropdownRef} className={cn("relative", isOpen && "dropdown-open", className)}>
      <button
        ref={buttonRef}
        type="button"
        onClick={() => setIsOpen(!isOpen)}
        className="radio-select-button"
      >
        <span className={selectedOption ? "radio-select-selected" : "radio-select-placeholder"}>
          {selectedOption?.label || placeholder}
        </span>
        <ChevronDown className={cn("radio-select-icon", isOpen && "radio-select-icon-open")} />
      </button>

      {isOpen && (
        <div className={cn("radio-select-dropdown", dropdownPosition === 'top' && "radio-select-dropdown-top")}>
          {options.length > 5 && (
            <div style={{ padding: '8px 8px 4px' }}>
              <input
                ref={searchInputRef}
                type="text"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Search..."
                className="radio-select-search"
              />
            </div>
          )}
          <div className="radio-select-options" style={{ maxHeight: '240px', overflowY: 'auto' }}>
            {filteredOptions.length === 0 ? (
              <div className="radio-select-option" style={{ justifyContent: 'center', color: '#999' }}>No results found</div>
            ) : (
              filteredOptions.map((option) => (
                <button
                  key={option.value}
                  type="button"
                  onClick={() => {
                    onValueChange(option.value)
                    setIsOpen(false)
                    setSearch("")
                  }}
                  className="radio-select-option"
                >
                  <div className="radio-select-radio-container">
                    <div className={value === option.value ? "radio-select-radio-checked" : "radio-select-radio-unchecked"}>
                      {value === option.value && <div className="radio-select-radio-dot" />}
                    </div>
                  </div>
                  <span className="radio-select-option-label">{option.label}</span>
                </button>
              ))
            )}
          </div>
        </div>
      )}
    </div>
  )
}

interface MultiSelectProps {
  value: string[]
  onValueChange: (value: string[]) => void
  options: { value: string; label: string }[]
  placeholder?: string
  className?: string
}

function MultiSelect({ value, onValueChange, options, placeholder, className }: MultiSelectProps) {
  const [isOpen, setIsOpen] = useState(false)
  const [search, setSearch] = useState("")
  const [dropdownPosition, setDropdownPosition] = useState<'bottom' | 'top'>('bottom')
  const selectedOptions = options.filter((opt) => value.includes(opt.value))
  const dropdownRef = useRef<HTMLDivElement>(null)
  const buttonRef = useRef<HTMLButtonElement>(null)
  const searchInputRef = useRef<HTMLInputElement>(null)

  const filteredOptions = search
    ? options.filter((opt) => opt.label.toLowerCase().includes(search.toLowerCase()))
    : options

  const toggleOption = (optionValue: string) => {
    if (value.includes(optionValue)) {
      onValueChange(value.filter((v) => v !== optionValue))
    } else {
      onValueChange([...value, optionValue])
    }
  }

  const removeOption = (optionValue: string, e: React.MouseEvent) => {
    e.stopPropagation()
    onValueChange(value.filter((v) => v !== optionValue))
  }

  useEffect(() => {
    function handleClickOutside(event: MouseEvent) {
      if (dropdownRef.current && !dropdownRef.current.contains(event.target as Node)) {
        setIsOpen(false)
        setSearch("")
      }
    }

    if (isOpen) {
      document.addEventListener('mousedown', handleClickOutside)
      setTimeout(() => searchInputRef.current?.focus(), 50)
    }

    return () => {
      document.removeEventListener('mousedown', handleClickOutside)
    }
  }, [isOpen])

  useEffect(() => {
    if (isOpen && buttonRef.current) {
      const rect = buttonRef.current.getBoundingClientRect()
      const spaceBelow = window.innerHeight - rect.bottom
      const dropdownHeight = 300

      if (spaceBelow < dropdownHeight && rect.top > dropdownHeight) {
        setDropdownPosition('top')
      } else {
        setDropdownPosition('bottom')
      }
    }
  }, [isOpen])

  return (
    <div ref={dropdownRef} className={cn("relative", isOpen && "dropdown-open", className)}>
      <button
        ref={buttonRef}
        type="button"
        onClick={() => setIsOpen(!isOpen)}
        className="multi-select-button"
      >
        <div className="multi-select-content">
          {selectedOptions.length > 0 ? (
            <div className="multi-select-tags">
              {selectedOptions.map((option) => (
                <span key={option.value} className="multi-select-tag">
                  {option.label}
                  <button
                    type="button"
                    onClick={(e) => removeOption(option.value, e)}
                    className="multi-select-tag-remove"
                  >
                    ×
                  </button>
                </span>
              ))}
            </div>
          ) : (
            <span className="radio-select-placeholder">{placeholder}</span>
          )}
        </div>
        <ChevronDown className={cn("radio-select-icon", isOpen && "radio-select-icon-open")} />
      </button>

      {isOpen && (
        <div className={cn("radio-select-dropdown", dropdownPosition === 'top' && "radio-select-dropdown-top")}>
          {options.length > 5 && (
            <div style={{ padding: '8px 8px 4px' }}>
              <input
                ref={searchInputRef}
                type="text"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Search..."
                className="radio-select-search"
              />
            </div>
          )}
          <div className="radio-select-options" style={{ maxHeight: '240px', overflowY: 'auto' }}>
            {filteredOptions.length === 0 ? (
              <div className="radio-select-option" style={{ justifyContent: 'center', color: '#999' }}>No results found</div>
            ) : (
              filteredOptions.map((option) => (
                <button
                  key={option.value}
                  type="button"
                  onClick={() => toggleOption(option.value)}
                  className="radio-select-option"
              >
                <div className="multi-select-checkbox-container">
                  <div className={value.includes(option.value) ? "multi-select-checkbox-checked" : "multi-select-checkbox-unchecked"}>
                    {value.includes(option.value) && (
                      <svg className="multi-select-checkbox-icon" fill="currentColor" viewBox="0 0 20 20">
                        <path
                          fillRule="evenodd"
                          d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z"
                          clipRule="evenodd"
                        />
                      </svg>
                    )}
                  </div>
                </div>
                <span className="radio-select-option-label">{option.label}</span>
              </button>
              ))
            )}
          </div>
        </div>
      )}
    </div>
  )
}

interface CarrierRow {
  id: string
  name: string
  carrierUrl: string
  emptyInput: string
}

interface EmailStatus {
  status: string
  enabled: boolean
  configKey: string
}

interface OrderStatus {
  id: string
  name: string
}

interface SettingsValues {
  invoiceOption: string
  confirmationEmail: string
  autoShip: boolean
  autoShipStatuses: string[]
  carriers: CarrierRow[]
  debugMode: boolean
  psAccountsOnboarding: boolean
  logLevel: string
  logoDisplay: string
  cssPath: string
  translateMollie: string
  expressComponent: boolean
  expressPlacements: ExpressPlacements
  statusMappings: StatusMapping[]
  emailStatuses: EmailStatus[]
}

const AdvancedSettings: React.FC = () => {
  const { t } = useAdvancedSettingsTranslations()
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [footerRef, footerPinned] = useStickyPinned<HTMLDivElement>()
  const [notConfigured, setNotConfigured] = useState(false)
  const [notification, setNotification] = useState<{ message: string; type: 'success' | 'error' } | null>(null)
  const [invoiceOption, setInvoiceOption] = useState("default")
  const [confirmationEmail, setConfirmationEmail] = useState("paid")
  const [autoShip, setAutoShip] = useState(true)
  const [autoShipStatuses, setAutoShipStatuses] = useState<string[]>(["shipped"])
  const [debugMode, setDebugMode] = useState(false)
  const [psAccountsOnboarding, setPsAccountsOnboarding] = useState(false)
  const [logLevel, setLogLevel] = useState("")
  const [logoDisplay, setLogoDisplay] = useState("")
  const [translateMollie, setTranslateMollie] = useState("")
  const [cssPath, setCssPath] = useState("")
  const [expressComponent, setExpressComponent] = useState(false)
  const [expressPlacements, setExpressPlacements] = useState<ExpressPlacements>({ cart: false, checkout: false, payment: true })
  const [expressLiveReady, setExpressLiveReady] = useState(true)

  const [carriers, setCarriers] = useState<CarrierRow[]>([])

  const [statusMappings, setStatusMappings] = useState<StatusMapping[]>([])
  const [emailStatuses, setEmailStatuses] = useState<EmailStatus[]>([])
  const [statusMappingOpen, setStatusMappingOpen] = useState(false)
  const [emailStatusesOpen, setEmailStatusesOpen] = useState(false)
  const [orderStatuses, setOrderStatuses] = useState<OrderStatus[]>([])
  const [invoiceOptions, setInvoiceOptions] = useState<{ id: string; name: string }[]>([])
  const [confirmationEmailOptions, setConfirmationEmailOptions] = useState<{ id: string; name: string }[]>([])
  const [logLevelOptions, setLogLevelOptions] = useState<{ id: string; name: string }[]>([])
  const [logoDisplayOptions, setLogoDisplayOptions] = useState<{ id: string; name: string }[]>([])
  const [translateMollieOptions, setTranslateMollieOptions] = useState<{ id: string; name: string }[]>([])
  const [savedValues, setSavedValues] = useState<SettingsValues | null>(null)

  const values: SettingsValues = {
    invoiceOption,
    confirmationEmail,
    autoShip,
    autoShipStatuses,
    carriers,
    debugMode,
    psAccountsOnboarding,
    logLevel,
    logoDisplay,
    cssPath,
    translateMollie,
    expressComponent,
    expressPlacements,
    statusMappings,
    emailStatuses,
  }

  const changedCount = savedValues
    ? (Object.keys(values) as (keyof SettingsValues)[]).filter((key) => JSON.stringify(values[key]) !== JSON.stringify(savedValues[key])).length
    : 0
  const isDirty = changedCount > 0

  const applyValues = (next: SettingsValues) => {
    setInvoiceOption(next.invoiceOption)
    setConfirmationEmail(next.confirmationEmail)
    setAutoShip(next.autoShip)
    setAutoShipStatuses(next.autoShipStatuses)
    setCarriers(next.carriers)
    setDebugMode(next.debugMode)
    setPsAccountsOnboarding(next.psAccountsOnboarding)
    setLogLevel(next.logLevel)
    setLogoDisplay(next.logoDisplay)
    setCssPath(next.cssPath)
    setTranslateMollie(next.translateMollie)
    setExpressComponent(next.expressComponent)
    setExpressPlacements(next.expressPlacements)
    setStatusMappings(next.statusMappings)
    setEmailStatuses(next.emailStatuses)
  }

  const expressPlacementToggles: { placement: keyof ExpressPlacements; label: string; description?: string }[] = [
    { placement: "cart", label: t('expressPlacementCart'), description: t('expressPlacementCollectInfo') },
    { placement: "checkout", label: t('expressPlacementCheckout'), description: t('expressPlacementCollectInfo') },
    { placement: "payment", label: t('expressPlacementPayment') },
  ]

  const carrierUrlOptions = [
    { value: "do_not_auto_ship", label: t('doNotAutoShip') },
    { value: "no_tracking_info", label: t('noTrackingInfo') },
    { value: "carrier_url", label: t('carrierUrl') },
    { value: "custom_url", label: t('customUrl') },
    { value: "module", label: t('module') },
  ]

  useEffect(() => {
    loadSettings()
  }, [])

  useEffect(() => {
    if (notification) {
      const timer = setTimeout(() => {
        setNotification(null)
      }, 5000)
      return () => clearTimeout(timer)
    }
  }, [notification])

  const loadSettings = async () => {
    try {
      setLoading(true)
      setNotConfigured(false)
      const response = await advancedSettingsApiService.getSettings()

      if (!response.success && response.not_configured) {
        setNotConfigured(true)
        setLoading(false)
        return
      }

      if (response.success && response.data) {
        const data = response.data
        const invoiceOpts = data.options?.invoiceOptions || []
        const confirmEmailOpts = data.options?.confirmationEmailOptions || []
        const logLevelOpts = data.options?.logLevelOptions || []
        const logoDisplayOpts = data.options?.logoDisplayOptions || []
        const translateMollieOpts = data.options?.translateMollieOptions || []

        setInvoiceOptions(invoiceOpts)
        setConfirmationEmailOptions(confirmEmailOpts)
        setLogLevelOptions(logLevelOpts)
        setLogoDisplayOptions(logoDisplayOpts)
        setTranslateMollieOptions(translateMollieOpts)
        setExpressLiveReady(data.expressLiveReady !== false)

        const mappedCarriers = data.carriers.map((carrier: CarrierData) => ({
          id: carrier.id,
          name: carrier.name,
          carrierUrl: carrier.urlSource || "",
          emptyInput: carrier.customUrl || "",
        }))
        const loaded: SettingsValues = {
          invoiceOption: data.invoiceOption || invoiceOpts[0]?.id || "",
          confirmationEmail: data.confirmationEmail || confirmEmailOpts[0]?.id || "",
          autoShip: data.autoShip || false,
          autoShipStatuses: data.autoShipStatuses || [],
          carriers: mappedCarriers,
          debugMode: data.debugMode || false,
          psAccountsOnboarding: data.psAccountsOnboarding || false,
          logLevel: data.logLevel || logLevelOpts[0]?.id || "",
          logoDisplay: data.logoDisplay || logoDisplayOpts[0]?.id || "",
          cssPath: data.cssPath || "",
          translateMollie: data.translateMollie || translateMollieOpts[0]?.id || "",
          expressComponent: data.expressComponent || false,
          expressPlacements: data.expressPlacements || { cart: false, checkout: false, payment: true },
          statusMappings: data.statusMappings || [],
          emailStatuses: data.emailStatuses || [],
        }
        applyValues(loaded)
        setSavedValues(loaded)
        setOrderStatuses(data.options?.orderStatuses || [])
      }
    } catch (error) {
      console.error('Failed to load settings:', error)
      setNotification({ message: t('loadError'), type: 'error' })
    } finally {
      setLoading(false)
    }
  }

  const saveSettings = async () => {
    try {
      setSaving(true)
      const carriersData: SaveCarrierData[] = carriers.map(carrier => ({
        id: carrier.id,
        urlSource: carrier.carrierUrl,
        customUrl: carrier.emptyInput,
      }))

      const response = await advancedSettingsApiService.saveSettings({
        invoiceOption,
        confirmationEmail,
        autoShip,
        autoShipStatuses,
        carriers: carriersData,
        debugMode,
        psAccountsOnboarding,
        logLevel,
        logoDisplay,
        cssPath,
        translateMollie,
        expressComponent,
        expressPlacements,
        statusMappings,
        emailStatuses,
      })

      if (response.success) {
        setNotification({ message: t('saveSuccess'), type: 'success' })
        setSavedValues(values)
      } else {
        setNotification({ message: response.message || t('saveError'), type: 'error' })
        const fieldErrors = response.fieldErrors ?? []
        if (statusMappings.some((mapping) => fieldErrors.includes(mapping.configKey))) {
          setStatusMappingOpen(true)
        }
      }
    } catch (error) {
      console.error('Failed to save settings:', error)
      setNotification({ message: t('saveError'), type: 'error' })
    } finally {
      setSaving(false)
    }
  }


  const toggleEmailStatus = (configKey: string) => {
    setEmailStatuses((prev) => prev.map((item) => (item.configKey === configKey ? { ...item, enabled: !item.enabled } : item)))
  }

  const handleStatusMappingChange = (configKey: string, prestashopStatus: string) => {
    setStatusMappings((prev) => prev.map((item) => (item.configKey === configKey ? { ...item, prestashopStatus } : item)))
  }

  const handleCarrierUrlChange = (id: string, value: string) => {
    setCarriers((prev) => prev.map((carrier) => (carrier.id === id ? { ...carrier, carrierUrl: value } : carrier)))
  }

  const handleEmptyInputChange = (id: string, value: string) => {
    setCarriers((prev) => prev.map((carrier) => (carrier.id === id ? { ...carrier, emptyInput: value } : carrier)))
  }

  if (window.mollieAdvancedSettingsConfig?.multistoreRestricted) {
    return (
      <MultistoreRestrictionNotice
        title={t('multistoreRestrictedTitle')}
        message={t('multistoreRestrictedMessage')}
      />
    )
  }

  if (loading) {
    return <AdvancedSettingsSkeleton />
  }

  if (notConfigured) {
    return (
      <div className="advanced-settings">
        <div className="settings-header">
          <h1>{t('advancedSettings')}</h1>
          <p className="settings-subtitle">{t('subtitle')}</p>
        </div>
        <div className="bg-yellow-50 border border-yellow-200 rounded-lg p-6 flex items-start gap-3">
          <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="text-yellow-600 mt-0.5 flex-shrink-0">
            <circle cx="12" cy="12" r="10"></circle>
            <path d="M12 16v-4"></path>
            <path d="M12 8h.01"></path>
          </svg>
          <div className="text-sm text-yellow-800">
            <p className="font-medium mb-2">{t('apiNotConfigured')}</p>
            <p>{t('apiNotConfiguredMessage')}</p>
          </div>
        </div>
      </div>
    )
  }

  const orderStatusOptions = orderStatuses.map((status) => ({ value: status.id, label: status.name }))
  const statusMappingOptions = (mapping: StatusMapping) =>
    mapping.allowSkip ? [{ value: SKIP_STATUS_ID, label: t('skipThisStatus') }, ...orderStatusOptions] : orderStatusOptions
  const mappedStatusCount = statusMappings.filter(
    (mapping) =>
      (mapping.allowSkip && mapping.prestashopStatus === SKIP_STATUS_ID) ||
      orderStatuses.some((status) => status.id === mapping.prestashopStatus)
  ).length
  const enabledEmailCount = emailStatuses.filter((email) => email.enabled).length

  return (
    <div className="advanced-settings">
      {notification && (
        <div
          data-testid="advanced-settings-notification"
          className={`fixed right-6 top-6 z-[9999] border rounded-lg p-4 flex items-center gap-3 shadow-lg min-w-[320px] max-w-[500px] ${
            notification.type === 'success'
              ? 'bg-green-50 border-green-200'
              : 'bg-red-50 border-red-200'
          }`}
          style={{ animation: 'slideInRight 0.3s ease-out' }}
        >
          {notification.type === 'success' ? (
            <svg className="h-5 w-5 text-green-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
          ) : (
            <svg className="h-5 w-5 text-red-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
          )}
          <div className={`text-sm font-medium ${notification.type === 'success' ? 'text-green-800' : 'text-red-800'}`}>
            {notification.message}
          </div>
          <button
            onClick={() => setNotification(null)}
            className="ml-auto text-gray-500 hover:text-gray-700"
          >
            <svg className="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>
      )}

      <div className="settings-header">
        <h1>{t('advancedSettings')}</h1>
        <p className="settings-subtitle">{t('subtitle')}</p>
      </div>

      <section className="settings-section">
        <h2 className="section-title">{t('orderSettings')}</h2>

        <div className="form-group">
          <label className="form-label">{t('invoiceOption')}</label>
          <RadioSelect
            value={invoiceOption}
            onValueChange={setInvoiceOption}
            options={invoiceOptions.map(opt => ({ value: opt.id, label: opt.name }))}
            placeholder={t('selectOption')}
          />
        </div>

        <div className="info-box">
          <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="info-icon">
            <circle cx="12" cy="12" r="10"></circle>
            <path d="M12 16v-4"></path>
            <path d="M12 8h.01"></path>
          </svg>
          <div className="info-content">
            <p>{t('invoiceDefaultExplanation')}</p>
            <p>{t('invoiceAuthorizedExplanation')}</p>
            <p>{t('invoiceShipmentExplanation')}</p>
          </div>
        </div>

        <div className="form-group">
          <label className="form-label">{t('confirmationEmail')}</label>
          <RadioSelect
            value={confirmationEmail}
            onValueChange={setConfirmationEmail}
            options={confirmationEmailOptions.map(opt => ({ value: opt.id, label: opt.name }))}
            placeholder={t('selectOption')}
          />
        </div>
      </section>

      <section className="settings-section">
        <h2 className="section-title">{t('shippingSettings')}</h2>

        <div className="toggle-group">
          <div className="toggle-content">
            <div>
              <div className="toggle-label">{t('autoShipLabel')}</div>
              <div className="toggle-description">{t('autoShipDescription')}</div>
            </div>
            <label className="toggle-switch">
              <input type="checkbox" checked={autoShip} onChange={(e) => setAutoShip(e.target.checked)} />
              <span className="toggle-slider"></span>
            </label>
            <span className="toggle-status">{autoShip ? t('enabled') : t('disabled')}</span>
          </div>
        </div>

        <div className="form-group">
          <label className="form-label">{t('autoShipStatusesLabel')}</label>
          <MultiSelect
            value={autoShipStatuses}
            onValueChange={setAutoShipStatuses}
            options={orderStatuses.map(status => ({ value: status.id, label: status.name }))}
            placeholder={t('selectStatuses')}
          />
        </div>

        <div className="form-group">
          <label className="form-label">{t('sendShipmentInfo')}</label>
        </div>

        <div className="info-box">
          <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="info-icon">
            <circle cx="12" cy="12" r="10"></circle>
            <path d="M12 16v-4"></path>
            <path d="M12 8h.01"></path>
          </svg>
          <div className="info-content">
            <p>{t('shipmentConfigInfo')}</p>
            <p>{t('carrierVariablesInfo')}</p>
            <ul>
              <li>
                <strong>%shipping_number%</strong> - {t('shippingNumber')}
              </li>
              <li>
                <strong>%track.trace_code%</strong> - {t('trackingCode')}
              </li>
              <li>
                <strong>%mollie.postal.code%</strong> - {t('billingPostcode')}
              </li>
              <li>
                <strong>%delivery.country_iso%</strong> - {t('shippingCountryCode')}
              </li>
              <li>
                <strong>%delivery.postal.code%</strong> - {t('shippingPostcode')}
              </li>
              <li>
                <strong>%lang_iso%</strong> - {t('languageCode')}
              </li>
            </ul>
          </div>
        </div>

        <div className="carrier-table">
          {carriers.map((carrier) => (
            <div key={carrier.id} className="carrier-row">
              <div className="carrier-col carrier-name">{carrier.name}</div>
              <div className="carrier-col carrier-select">
                <RadioSelect
                  value={carrier.carrierUrl}
                  onValueChange={(value) => handleCarrierUrlChange(carrier.id, value)}
                  options={carrierUrlOptions}
                  placeholder={t('selectOption')}
                />
              </div>
              <div className="carrier-col carrier-input">
                <input
                  type="text"
                  className="form-input"
                  value={carrier.emptyInput}
                  onChange={(e) => handleEmptyInputChange(carrier.id, e.target.value)}
                  placeholder=""
                  disabled={carrier.carrierUrl !== "custom_url"}
                />
              </div>
            </div>
          ))}
        </div>
      </section>

      <section className="settings-section">
        <h2 className="section-title">{t('errorDebugging')}</h2>

        <div className="toggle-group">
          <div className="toggle-content">
            <div>
              <div className="toggle-label">{t('debugModeLabel')}</div>
              <div className="toggle-description">{t('debugModeDescription')}</div>
            </div>
            <label className="toggle-switch">
              <input type="checkbox" checked={debugMode} onChange={(e) => setDebugMode(e.target.checked)} />
              <span className="toggle-slider"></span>
            </label>
            <span className="toggle-status">{debugMode ? t('enabled') : t('disabled')}</span>
          </div>
        </div>

        <div className="form-group">
          <label className="form-label">{t('logLevelLabel')}</label>
          <div className="button-group">
            {logLevelOptions.map((option) => (
              <button
                key={option.id}
                className={`btn-group-item ${logLevel === option.id ? "active" : ""}`}
                onClick={() => setLogLevel(option.id)}
              >
                {option.name}
              </button>
            ))}
          </div>
        </div>
      </section>

      <section className="settings-section">
        <h2 className="section-title">{t('psAccountsOnboardingTitle')}</h2>

        <div className="toggle-group">
          <div className="toggle-content">
            <div>
              <div className="toggle-label">{t('psAccountsOnboardingLabel')}</div>
              <div className="toggle-description">{t('psAccountsOnboardingDescription')}</div>
            </div>
            <label className="toggle-switch">
              <input type="checkbox" checked={psAccountsOnboarding} onChange={(e) => setPsAccountsOnboarding(e.target.checked)} />
              <span className="toggle-slider"></span>
            </label>
            <span className="toggle-status">{psAccountsOnboarding ? t('enabled') : t('disabled')}</span>
          </div>
        </div>
      </section>

      <section className="settings-section">
        <h2 className="section-title">{t('visualSettings')}</h2>

        <div className="form-group">
          <label className="form-label">{t('logoDisplay')}</label>
          <div className="button-group">
            {logoDisplayOptions.map((option) => (
              <button
                key={option.id}
                className={`btn-group-item ${logoDisplay === option.id ? "active" : ""}`}
                onClick={() => setLogoDisplay(option.id)}
              >
                {option.name}
              </button>
            ))}
          </div>
          <div className="checkout-preview">
            <span>{t('checkoutPreview')}</span>
            <div className="checkout-preview-card">
              <img
                src={logoDisplay === "big"
                  ? "https://www.mollie.com/external/icons/payment-methods/creditcard%402x.png"
                  : "https://www.mollie.com/external/icons/payment-methods/creditcard.png"
                }
                alt="Card"
                className={`payment-card-icon ${logoDisplay === "hide" ? "hidden" : ""}`}
              />
              <span className="preview-label">Card</span>
            </div>
          </div>
        </div>

        <div className="form-group">
          <label className="form-label">{t('customCssPath')}</label>
          <input
            type="text"
            className="form-input"
            placeholder="modules/mollie/custom.css"
            value={cssPath}
            onChange={(e) => setCssPath(e.target.value)}
          />
        </div>

        <div className="form-group">
          <label className="form-label">{t('translateMollie')}</label>
          <RadioSelect
            value={translateMollie}
            onValueChange={setTranslateMollie}
            options={translateMollieOptions.map(opt => ({ value: opt.id, label: opt.name }))}
            placeholder={t('selectOption')}
          />
        </div>
      </section>

      <section className="settings-section">
        <h2 className="section-title">{t('expressCheckout')}</h2>

        {!expressLiveReady && (
          <div className="bg-amber-50 border border-amber-200 rounded-lg p-4 mb-5 flex items-start gap-3">
            <AlertCircle className="h-5 w-5 text-amber-600 mt-0.5 flex-shrink-0" />
            <div className="flex-1 text-sm text-amber-800">{t('expressCheckoutLiveOnly')}</div>
          </div>
        )}

        <div className="toggle-group">
          <div className="toggle-content toggle-content--aligned">
            <div>
              <div className="toggle-label">{t('expressCheckoutEnable')}</div>
              <div className="toggle-description">{t('expressCheckoutInfo')}</div>
            </div>
            <label className="toggle-switch">
              <input type="checkbox" checked={expressComponent} onChange={(e) => setExpressComponent(e.target.checked)} />
              <span className="toggle-slider"></span>
            </label>
            <span className="toggle-status">{expressComponent ? t('enabled') : t('disabled')}</span>
          </div>
        </div>

        {expressPlacementToggles.map(({ placement, label, description }) => (
          <div key={placement} className={`toggle-group${expressComponent ? '' : ' is-disabled'}`}>
            <div className="toggle-content toggle-content--aligned">
              <div>
                <div className="toggle-label">{label}</div>
                {description && <div className="toggle-description">{description}</div>}
              </div>
              <label className="toggle-switch">
                <input
                  type="checkbox"
                  data-testid={`advanced-settings-express-placement-${placement}`}
                  checked={expressPlacements[placement]}
                  disabled={!expressComponent}
                  onChange={(e) => setExpressPlacements((current) => ({ ...current, [placement]: e.target.checked }))}
                />
                <span className="toggle-slider"></span>
              </label>
              <span className="toggle-status">{expressPlacements[placement] ? t('enabled') : t('disabled')}</span>
            </div>
          </div>
        ))}
      </section>

      <CollapsibleSection
        title={t('orderStatusMapping')}
        summary={t('statusMappingSummary', String(mappedStatusCount), String(statusMappings.length))}
        open={statusMappingOpen}
        onToggle={() => setStatusMappingOpen((v) => !v)}
        testId="advanced-settings-status-mapping-toggle"
      >

        <div className="info-box">
          <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="info-icon">
            <circle cx="12" cy="12" r="10"></circle>
            <path d="M12 16v-4"></path>
            <path d="M12 8h.01"></path>
          </svg>
          <div className="info-content">
            <p>{t('statusMappingInfo')}</p>
          </div>
        </div>

        <div className="status-mapping-table">
          {statusMappings.map((mapping) => (
            <div key={mapping.configKey} className="status-mapping-row" data-testid={`status-mapping-row-${mapping.configKey}`}>
              <div className="status-mapping-col">
                <div className="status-label">{mapping.mollieStatus}</div>
                <div className="status-sublabel">{t('molliePaymentStatus')}</div>
              </div>
              <div className="status-mapping-col">
                <div className="status-sublabel" style={{ textAlign: 'right' }}>{t('prestashopOrderStatus')}</div>
              </div>
              <div className="status-mapping-col">
                <RadioSelect
                  value={mapping.prestashopStatus}
                  onValueChange={(value) => handleStatusMappingChange(mapping.configKey, value)}
                  options={statusMappingOptions(mapping)}
                  placeholder={t('selectStatus')}
                />
              </div>
            </div>
          ))}
        </div>
      </CollapsibleSection>

      <CollapsibleSection
        title={t('orderStatusEmails')}
        summary={t('emailStatusSummary', String(enabledEmailCount), String(emailStatuses.length))}
        open={emailStatusesOpen}
        onToggle={() => setEmailStatusesOpen((v) => !v)}
        testId="advanced-settings-email-statuses-toggle"
      >

        <div className="info-box">
          <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="info-icon">
            <circle cx="12" cy="12" r="10"></circle>
            <path d="M12 16v-4"></path>
            <path d="M12 8h.01"></path>
          </svg>
          <div className="info-content">
            <p>{t('emailStatusInfo')}</p>
          </div>
        </div>

        <div className="email-status-list">
          {emailStatuses.map((email) => (
            <div key={email.configKey} className="email-status-row">
              <div className="email-status-info">
                <div className="status-label">{email.status}</div>
                <div className="status-sublabel">{t('prestashopOrderStatus')}</div>
              </div>
              <div className="email-status-toggle">
                <label className="toggle-switch">
                  <input type="checkbox" checked={email.enabled} onChange={() => toggleEmailStatus(email.configKey)} />
                  <span className="toggle-slider"></span>
                </label>
                <span className="toggle-label-text">{t('sendEmailOnStatus')}</span>
              </div>
            </div>
          ))}
        </div>
      </CollapsibleSection>

      <div ref={footerRef} className={cn("settings-footer", footerPinned && "is-pinned")}>
        <div data-testid="advanced-settings-save-status" className="save-status">
          <span className={cn("save-status-dot", isDirty && "save-status-dot-dirty")} />
          {isDirty ? (
            <>
              <span className="save-status-label">{t('unsavedChanges')}</span>
              <span className="save-status-detail">
                {" · "}
                {changedCount === 1 ? t('oneSettingChanged') : t('settingsChanged', String(changedCount))}
              </span>
            </>
          ) : (
            <span className="save-status-detail">{t('allChangesSaved')}</span>
          )}
        </div>
        <div className="settings-footer-actions">
          <button
            data-testid="advanced-settings-discard"
            className="btn-discard-settings"
            onClick={() => savedValues && applyValues(savedValues)}
            disabled={saving || !isDirty}
          >
            {t('discard')}
          </button>
          <button
            data-testid="advanced-settings-save"
            className="btn-save-settings"
            onClick={saveSettings}
            disabled={saving || !isDirty}
          >
            {saving ? t('saving') : t('saveSettings')}
          </button>
        </div>
      </div>
    </div>
  )
}

export default AdvancedSettings
