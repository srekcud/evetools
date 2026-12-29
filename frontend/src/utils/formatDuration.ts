export type DurationStyle = 'compact' | 'clock' | 'paddedMinutes'

export interface DurationOptions {
  style?: DurationStyle
  placeholder?: string
}

const UNKNOWN_DURATION = '---'
const SECONDS_PER_MINUTE = 60
const MINUTES_PER_HOUR = 60
const HOURS_PER_DAY = 24
const SECONDS_PER_HOUR = SECONDS_PER_MINUTE * MINUTES_PER_HOUR

function twoDigits(value: number): string {
  return String(value).padStart(2, '0')
}

function formatCompact(seconds: number): string {
  if (seconds < SECONDS_PER_MINUTE) return `${seconds}s`
  const minutes = Math.floor(seconds / SECONDS_PER_MINUTE)
  if (minutes < MINUTES_PER_HOUR) return `${minutes}m`
  const hours = Math.floor(minutes / MINUTES_PER_HOUR)
  const remainingMinutes = minutes % MINUTES_PER_HOUR
  if (hours < HOURS_PER_DAY) {
    return remainingMinutes > 0 ? `${hours}h ${remainingMinutes}m` : `${hours}h`
  }
  const days = Math.floor(hours / HOURS_PER_DAY)
  const remainingHours = hours % HOURS_PER_DAY
  return remainingHours > 0 ? `${days}d ${remainingHours}h` : `${days}d`
}

function hoursAndMinutes(seconds: number): { hours: number; minutes: number } {
  return {
    hours: Math.floor(seconds / SECONDS_PER_HOUR),
    minutes: Math.floor((seconds % SECONDS_PER_HOUR) / SECONDS_PER_MINUTE),
  }
}

function formatClock(seconds: number): string {
  const { hours, minutes } = hoursAndMinutes(seconds)
  return hours > 0 ? `${hours} h ${twoDigits(minutes)}` : `${minutes} min`
}

function formatPaddedMinutes(seconds: number): string {
  const { hours, minutes } = hoursAndMinutes(seconds)
  return hours > 0 ? `${hours}h ${twoDigits(minutes)}m` : `${minutes}m`
}

export function formatDuration(seconds: number | null | undefined, options: DurationOptions = {}): string {
  const { style = 'compact', placeholder } = options
  if (seconds === null || seconds === undefined) return placeholder ?? UNKNOWN_DURATION
  if (placeholder !== undefined && seconds <= 0) return placeholder
  if (style === 'clock') return formatClock(seconds)
  if (style === 'paddedMinutes') return formatPaddedMinutes(seconds)
  return formatCompact(seconds)
}
