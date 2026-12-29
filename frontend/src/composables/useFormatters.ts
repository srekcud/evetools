import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { formatDuration as formatDurationValue, type DurationOptions } from '@/utils/formatDuration'

// Module-level shared ref for date format (shared across all components)
export const dateFormat = ref<'eu' | 'us'>(
  (localStorage.getItem('evetools_date_format') as 'eu' | 'us') || 'eu'
)

export const VOLUME_UNIT = 'm³'
export const EVE_TIME_SUFFIX = 'EVE'

const UNKNOWN_VALUE_KEY = 'industry.inventionUnknown.label'
const EMPTY_DELTA = '—'
const PERCENT_DECIMALS = 1
const MS_PER_MINUTE = 60_000
const MINUTES_PER_HOUR = 60
const HOURS_PER_DAY = 24

function twoDigits(value: number): string {
  return String(value).padStart(2, '0')
}

function setDateFormat(format: 'eu' | 'us') {
  dateFormat.value = format
  localStorage.setItem('evetools_date_format', format)
}

/**
 * Composable for formatting values (ISK currency, dates)
 * Uses the current i18n locale for number formatting.
 * Uses the dateFormat setting (eu/us) for date formatting, independent of language.
 */
export function useFormatters() {
  const { locale, t } = useI18n()

  function getLocaleStr(): string {
    return locale.value === 'fr' ? 'fr-FR' : 'en-US'
  }

  function getDateLocaleStr(): string {
    return dateFormat.value === 'eu' ? 'fr-FR' : 'en-US'
  }

  function formatIsk(amount: number | undefined | null, decimals = 2): string {
    if (amount === undefined || amount === null) return '---'
    const abs = Math.abs(amount)
    const sign = amount < 0 ? '-' : ''
    const loc = getLocaleStr()
    if (abs >= 1_000_000_000) {
      return sign + (abs / 1_000_000_000).toLocaleString(loc, { minimumFractionDigits: decimals, maximumFractionDigits: decimals }) + ' B'
    }
    if (abs >= 1_000_000) {
      return sign + (abs / 1_000_000).toLocaleString(loc, { minimumFractionDigits: decimals, maximumFractionDigits: decimals }) + ' M'
    }
    if (abs >= 1_000) {
      return sign + (abs / 1_000).toLocaleString(loc, { minimumFractionDigits: decimals, maximumFractionDigits: decimals }) + ' K'
    }
    return amount.toLocaleString(loc, { maximumFractionDigits: 0 })
  }

  function formatIskFull(amount: number): string {
    return amount.toLocaleString(getLocaleStr(), { maximumFractionDigits: 0 }) + ' ISK'
  }

  function formatIskExact(amount: number): string {
    return amount.toLocaleString(getLocaleStr(), { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ISK'
  }

  function formatDate(dateStr: string, options: { withTime?: boolean } = {}): string {
    if (options.withTime) {
      return new Date(dateStr).toLocaleDateString(getDateLocaleStr(), {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
      })
    }
    return new Date(dateStr).toLocaleDateString(getDateLocaleStr(), {
      day: '2-digit',
      month: '2-digit',
      year: '2-digit',
    })
  }

  function formatDateTime(dateStr: string): string {
    const moment = new Date(dateStr)
    const day = `${moment.getUTCFullYear()}-${twoDigits(moment.getUTCMonth() + 1)}-${twoDigits(moment.getUTCDate())}`
    return `${day} ${twoDigits(moment.getUTCHours())}:${twoDigits(moment.getUTCMinutes())} ${EVE_TIME_SUFFIX}`
  }

  function formatTime(dateStr: string): string {
    return new Date(dateStr).toLocaleTimeString(getDateLocaleStr(), {
      hour: '2-digit',
      minute: '2-digit',
      hourCycle: 'h23',
    })
  }

  function formatTimeSince(dateStr: string | null, now: Date = new Date()): string {
    if (!dateStr) return t('common.status.never')
    const diff = Math.max(0, now.getTime() - new Date(dateStr).getTime())
    const minutes = Math.floor(diff / MS_PER_MINUTE)
    if (minutes < 1) return t('common.time.justNow')
    if (minutes < MINUTES_PER_HOUR) return t('common.time.minutesAgo', { minutes })
    const hours = Math.floor(minutes / MINUTES_PER_HOUR)
    if (hours < HOURS_PER_DAY) return t('common.time.hoursAgo', { hours })
    return t('common.time.daysAgo', { days: Math.floor(hours / HOURS_PER_DAY) })
  }

  function formatDuration(seconds: number | null | undefined, options?: DurationOptions): string {
    return formatDurationValue(seconds, options)
  }

  function formatNumber(value: number | undefined | null, decimals = 2): string {
    if (value === undefined || value === null) return '---'
    return value.toLocaleString(getLocaleStr(), { maximumFractionDigits: decimals })
  }

  function formatVolume(value: number | undefined | null, decimals = 2): string {
    if (value === undefined || value === null) return '---'
    return `${formatNumber(value, decimals)} ${VOLUME_UNIT}`
  }

  function unknownLabel(): string {
    return t(UNKNOWN_VALUE_KEY)
  }

  function formatCost(cost: number | undefined | null): string {
    return cost == null ? unknownLabel() : formatIsk(cost)
  }

  function formatCostDelta(delta: number | undefined | null): string {
    if (delta == null || delta === 0) return EMPTY_DELTA
    return `${delta > 0 ? '+' : ''}${formatIsk(delta)}`
  }

  function formatMargin(percent: number | undefined | null): string {
    if (percent == null) return unknownLabel()
    return `${percent >= 0 ? '+' : ''}${percent.toFixed(PERCENT_DECIMALS)}%`
  }

  function formatPercent(percent: number | undefined | null): string {
    if (percent == null) return unknownLabel()
    return `${percent.toFixed(PERCENT_DECIMALS)}%`
  }

  // Alias for backward compatibility
  const formatIskShort = formatIsk
  const formatCompact = formatIsk

  return {
    formatIsk,
    formatIskShort,
    formatCompact,
    formatIskFull,
    formatIskExact,
    formatDate,
    formatDateTime,
    formatTime,
    formatTimeSince,
    formatDuration,
    formatCost,
    formatCostDelta,
    formatMargin,
    formatPercent,
    formatNumber,
    formatVolume,
    dateFormat,
    setDateFormat,
  }
}
