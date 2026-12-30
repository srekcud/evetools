import type { Properties } from 'posthog-js'
import { scrubIds } from '@/analytics/urls'

const QUERY_STRING = /\?[^\s'"]*=[^\s'"]*/g
const SERVER_WORDED_ERRORS: readonly string[] = ['ApiError']

export function exceptionAutocapture() {
  return {
    capture_unhandled_errors: true,
    capture_unhandled_rejections: true,
    capture_console_errors: false,
  }
}

export function anonymiseExceptions(exceptions: Properties[]): Properties[] {
  return exceptions.map(exception => {
    if (typeof exception.value !== 'string') return exception
    const value = SERVER_WORDED_ERRORS.includes(exception.type) ? exception.type : scrubIds(exception.value.replace(QUERY_STRING, ''))
    return { ...exception, value }
  })
}
