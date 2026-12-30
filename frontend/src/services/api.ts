import router from '@/router'
import { useRateLimitStore } from '@/stores/rateLimit'
import { parseApiResponse } from '@/utils/jsonld'
import { trackRead, untilLightReadsAnswered } from '@/composables/useReadActivity'
import { INDUSTRY_PLACE_ACTIONS_ENDPOINT, INDUSTRY_SLOTS_ENDPOINT } from '@/services/keptEndpoints'
import { forgetPendingReads, sharedRead } from '@/services/pendingReads'
import { forgetAllAnswers } from '@/services/keptAnswers'
import { withProfilerParameter } from '@/services/profilerMode'

/**
 * API Platform validation error structure
 */
export interface ApiValidationViolation {
  propertyPath: string
  message: string
  code?: string
}

export interface ApiValidationError {
  '@type': 'ConstraintViolationList'
  status: number
  violations: ApiValidationViolation[]
  description: string
  detail: string
}

/**
 * Custom error class for API validation errors (422)
 */
export class ValidationError extends Error {
  public readonly violations: ApiValidationViolation[]
  public readonly status: number = 422

  constructor(data: ApiValidationError) {
    // Use description or build from violations
    const message = data.description || data.violations.map(v => v.message).join(', ')
    super(message)
    this.name = 'ValidationError'
    this.violations = data.violations || []
  }

  /**
   * Get error message for a specific field
   */
  getFieldError(field: string): string | null {
    const violation = this.violations.find(v => v.propertyPath === field)
    return violation?.message || null
  }

  /**
   * Get all field errors as a map
   */
  getFieldErrors(): Record<string, string> {
    const errors: Record<string, string> = {}
    for (const v of this.violations) {
      errors[v.propertyPath] = v.message
    }
    return errors
  }
}

/**
 * Check if an error is a ValidationError
 */
export function isValidationError(error: unknown): error is ValidationError {
  return error instanceof ValidationError
}

/**
 * Non-validation API error carrying the HTTP status, so callers can react to a specific code (e.g. 409)
 */
export class ApiError extends Error {
  constructor(message: string, public readonly status: number) {
    super(message)
    this.name = 'ApiError'
  }
}

export function apiErrorFallbackMessage(status: number): string {
  return `API error: ${status}`
}

export function carriesServerMessage(error: ApiError): boolean {
  return error.message !== apiErrorFallbackMessage(error.status)
}

export function apiFailureMessage(error: unknown, fallback: string): string {
  if (!(error instanceof Error)) return fallback
  if (error instanceof ApiError && !carriesServerMessage(error)) return fallback
  return error.message
}

/**
 * Endpoints that make ESI API calls and should be blocked when rate limited
 */
const ESI_ENDPOINTS = [
  '/characters/',
  '/assets',
  '/contracts',
  '/industry/search-structure',
  '/industry/corporation-structures',
  '/shopping-list',
  '/ansiblex',
  '/pve/',
  '/ledger/',
]

function isEsiEndpoint(endpoint: string): boolean {
  return ESI_ENDPOINTS.some(e => endpoint.includes(e))
}

/**
 * Flag to prevent multiple 401 redirects when several API calls fail simultaneously.
 */
let isRedirectingToLogin = false

/**
 * Custom event dispatched when a 401 error requires logout.
 * The auth store listens for this to clear its state.
 */
export const AUTH_LOGOUT_EVENT = 'auth:logout'

/**
 * Handle 401 Unauthorized errors by clearing token and redirecting to login.
 * Uses a flag to prevent multiple concurrent redirects.
 */
export function handleUnauthorized(): void {
  if (isRedirectingToLogin) {
    return
  }
  isRedirectingToLogin = true
  localStorage.removeItem('jwt_token')
  forgetAllAnswers()

  // Dispatch event for auth store to clear its state
  window.dispatchEvent(new CustomEvent(AUTH_LOGOUT_EVENT))

  router.push('/login').finally(() => {
    // Reset flag after navigation completes (or fails)
    isRedirectingToLogin = false
  })
}

function isRead(init?: RequestInit): boolean {
  return (init?.method?.toUpperCase() ?? 'GET') === 'GET'
}

async function forgettingReadsAround(write: () => Promise<Response>): Promise<Response> {
  forgetPendingReads()
  try {
    return await write()
  } finally {
    forgetPendingReads()
  }
}

const INDUSTRY_OPPORTUNITIES_ENDPOINT = '/industry/opportunities'
const HEAVY_READ_ENDPOINTS: readonly string[] = [INDUSTRY_SLOTS_ENDPOINT, INDUSTRY_PLACE_ACTIONS_ENDPOINT, INDUSTRY_OPPORTUNITIES_ENDPOINT]
const HEAVY_READ_MAX_WAIT_MS = 3000

function isHeavyRead(endpoint: string): boolean {
  return HEAVY_READ_ENDPOINTS.includes(endpoint.split('?')[0])
}

function sendSharedRead(input: RequestInfo | URL, init: RequestInit): Promise<Response> {
  return init.signal ? fetch(input, init) : sharedRead(input, init)
}

async function sendRequest(input: RequestInfo | URL, init: RequestInit, endpoint: string): Promise<Response> {
  if (!isRead(init)) return forgettingReadsAround(() => fetch(input, init))

  if (!isHeavyRead(endpoint)) return trackRead(() => sendSharedRead(input, init))

  return trackRead(async () => {
    await untilLightReadsAnswered(HEAVY_READ_MAX_WAIT_MS)
    return sendSharedRead(input, init)
  }, { heavy: true })
}

export interface ApiRequestOptions extends RequestInit {
  responseType?: 'json' | 'blob'
}

const UNPREFIXED_ROOTS = ['/auth/']

function requestUrl(endpoint: string): string {
  return UNPREFIXED_ROOTS.some(root => endpoint.startsWith(root)) ? endpoint : withProfilerParameter(`/api${endpoint}`)
}

/**
 * Centralized API request function with JWT handling and 401 redirect.
 */
export async function apiRequest<T>(
  endpoint: string,
  { responseType = 'json', ...options }: ApiRequestOptions = {},
): Promise<T> {
  const token = localStorage.getItem('jwt_token')
  const method = options.method?.toUpperCase() || 'GET'
  // API Platform requires application/merge-patch+json for PATCH requests
  const contentType = method === 'PATCH' ? 'application/merge-patch+json' : 'application/json'
  const headers: Record<string, string> = {
    'Content-Type': contentType,
    'X-Requested-With': 'XMLHttpRequest',
    ...(options.headers as Record<string, string>),
  }

  if (token) {
    headers['Authorization'] = `Bearer ${token}`
  }

  // Check if we're rate limited before making ESI-related requests
  const rateLimitStore = useRateLimitStore()
  if (rateLimitStore.isRateLimited && isEsiEndpoint(endpoint)) {
    throw new Error(`Rate limit actif (${rateLimitStore.remainingSeconds}s). Action bloquée.`)
  }

  const response = await sendRequest(requestUrl(endpoint), { ...options, headers }, endpoint)

  if (!response.ok) {
    if (response.status === 401) {
      handleUnauthorized()
      throw new Error('Session expirée. Veuillez vous reconnecter.')
    }

    // Handle rate limiting (420 from ESI or 429)
    if (response.status === 429 || response.status === 420) {
      const rateLimitStore = useRateLimitStore()
      rateLimitStore.setRateLimited()
      throw new Error('Rate limit ESI atteint. Veuillez patienter.')
    }

    // Handle validation errors (422) from API Platform
    if (response.status === 422) {
      const errorData = await safeJsonParse<ApiValidationError>(response).catch(() => null)
      if (errorData && errorData['@type'] === 'ConstraintViolationList') {
        throw new ValidationError(errorData)
      }
      // Fallback if not a proper validation error format
      throw new Error(errorData?.description || 'Erreur de validation')
    }

    type ErrorResponse = { error?: string; description?: string; detail?: string }
    const errorData = await safeJsonParse<ErrorResponse>(response).catch((): ErrorResponse => ({}))

    // Also check for rate limit in error message
    const errorMsg = errorData?.error
    if (errorMsg && (errorMsg.includes('rate limit') || errorMsg.includes('Rate limit') || errorMsg.includes('Error limited'))) {
      const rateLimitStore = useRateLimitStore()
      rateLimitStore.setRateLimited()
    }

    throw new ApiError(errorData?.error || errorData?.description || errorData?.detail || apiErrorFallbackMessage(response.status), response.status)
  }

  if (response.status === 204) return null as T
  if (responseType === 'blob') return await response.blob() as T
  const text = await response.text()
  if (text.trim() === '') return null as T
  return parseJsonText<T>(text)
}

/**
 * Safely parse JSON from a response that might have extra content appended
 * (e.g., Symfony debug toolbar HTML injected after JSON).
 * Automatically handles JSON-LD responses by stripping metadata.
 */
export async function safeJsonParse<T>(response: Response): Promise<T> {
  return parseJsonText<T>(await response.text())
}

function parseJsonText<T>(text: string): T {
  let data: unknown

  // Try normal JSON parse first
  try {
    data = JSON.parse(text)
  } catch {
    // If that fails, try to extract JSON from the beginning
    // JSON objects start with { and arrays start with [
    const firstChar = text.trim()[0]
    if (firstChar !== '{' && firstChar !== '[') {
      throw new Error('Response is not JSON')
    }

    // Find the matching closing bracket
    let depth = 0
    let inString = false
    let escapeNext = false
    const openBracket = firstChar
    const closeBracket = firstChar === '{' ? '}' : ']'

    for (let i = 0; i < text.length; i++) {
      const char = text[i]

      if (escapeNext) {
        escapeNext = false
        continue
      }

      if (char === '\\' && inString) {
        escapeNext = true
        continue
      }

      if (char === '"' && !escapeNext) {
        inString = !inString
        continue
      }

      if (inString) continue

      if (char === openBracket) {
        depth++
      } else if (char === closeBracket) {
        depth--
        if (depth === 0) {
          // Found the end of the JSON
          const jsonStr = text.substring(0, i + 1)
          data = JSON.parse(jsonStr)
          break
        }
      }
    }

    if (data === undefined) {
      throw new Error('Could not extract valid JSON from response')
    }
  }

  // Parse JSON-LD response (strip metadata, extract member for collections)
  return parseApiResponse<T>(data)
}

