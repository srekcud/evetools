import type { Properties } from 'posthog-js'
import { scrubIds } from '@/analytics/urls'

const QUERY_STRING = /\?[^\s'"]*=[^\s'"]*/g
const ENGINE_WORDED_ERRORS: readonly string[] = ['RangeError', 'ReferenceError', 'SyntaxError', 'TypeError']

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
    const value = ENGINE_WORDED_ERRORS.includes(exception.type) ? scrubIds(exception.value.replace(QUERY_STRING, '')) : exception.type
    return { ...exception, value }
  })
}
