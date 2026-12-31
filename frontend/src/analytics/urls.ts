import type { RouteLocationMatched, Router } from 'vue-router'
import type { CaptureResult, Properties } from 'posthog-js'
import { anonymiseExceptions } from '@/analytics/exceptions'

const ID_PATTERN = /[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|\d{5,}/gi
const ABSOLUTE_OR_ROOTED_URL = /^(https?:\/\/|\/)/
const URL_PROPERTY = /(url|pathname|referrer)$/i
const TITLE_PROPERTY = /title$/i
const REFERRER_PROPERTY = /referrer$/i
const REFERRING_DOMAIN_PROPERTY = /referring_domain$/i
const EXCEPTION_LIST_PROPERTY = '$exception_list'
const PERSON_PROPERTY_BAGS: readonly string[] = ['$set', '$set_once']
const UNKNOWN_ROUTE_NAME = 'not-found'
const PATTERNED_PARAMETER = /:(\w+)\(([^)]*)\)\??/g
const LITERAL_VALUES = /^[a-z][a-z0-9-]*(\|[a-z][a-z0-9-]*)*$/
const TEMPLATE_SEGMENT = /\/:/
const PAGE_QUERY_KEYS: readonly string[] = ['tab', 'page']
const PAGE_QUERY_VALUE = /^[a-z][a-z0-9-]{0,39}(\/[a-z0-9-]{1,60})?$/

interface MatchedRoute {
  name?: unknown
  matched: RouteLocationMatched[]
  params?: Record<string, unknown>
}

export function scrubIds(text: string): string {
  return text.replace(ID_PATTERN, ':id')
}

function parameterInTemplate(route: MatchedRoute, name: string, pattern: string): string {
  const value = route.params?.[name]
  const isListedValue = LITERAL_VALUES.test(pattern) && typeof value === 'string' && pattern.split('|').includes(value)
  return isListedValue ? value : `:${name}`
}

export function routeTemplate(route: MatchedRoute): string | null {
  const record = route.matched.at(-1)
  if (record === undefined || route.name === UNKNOWN_ROUTE_NAME) return null
  return record.path.replace(PATTERNED_PARAMETER, (_match, name: string, pattern: string) =>
    parameterInTemplate(route, name, pattern))
}

export function pageQuery(query: Record<string, unknown>): Record<string, string> {
  const kept: Record<string, string> = {}
  for (const key of PAGE_QUERY_KEYS) {
    const value = query[key]
    if (typeof value === 'string' && PAGE_QUERY_VALUE.test(value)) kept[key] = value
  }
  return kept
}

export function pagePath(template: string, query: Record<string, unknown>): string {
  const search = Object.entries(pageQuery(query)).map(([key, value]) => `${key}=${value}`).join('&')
  return search === '' ? template : `${template}?${search}`
}

function sameOriginPath(router: Router, url: URL): string {
  const template = TEMPLATE_SEGMENT.test(url.pathname) ? url.pathname : routeTemplate(router.resolve(url.pathname))
  if (template === null) return scrubIds(url.pathname)
  return pagePath(template, Object.fromEntries(url.searchParams))
}

export function sanitiseUrl(router: Router, raw: string): string {
  if (!ABSOLUTE_OR_ROOTED_URL.test(raw)) return raw
  const url = new URL(raw, window.location.origin)
  const path = url.origin === window.location.origin ? sameOriginPath(router, url) : scrubIds(url.pathname)
  return raw.startsWith('/') ? path : `${url.origin}${path}`
}

function isExternalReferrer(url: string): boolean {
  return ABSOLUTE_OR_ROOTED_URL.test(url) && new URL(url, window.location.origin).origin !== window.location.origin
}

function isExternalReferringDomain(domain: string): boolean {
  return domain !== window.location.hostname && !domain.startsWith('$')
}

function isExternalReferrerProperty(name: string, value: unknown): boolean {
  if (typeof value !== 'string') return false
  if (REFERRER_PROPERTY.test(name)) return isExternalReferrer(value)
  return REFERRING_DOMAIN_PROPERTY.test(name) && isExternalReferringDomain(value)
}

function sanitiseProperties(router: Router, properties: Properties): Properties {
  const sanitised: Properties = {}
  for (const [name, value] of Object.entries(properties)) {
    if (TITLE_PROPERTY.test(name) || isExternalReferrerProperty(name, value)) continue
    if (name === EXCEPTION_LIST_PROPERTY && Array.isArray(value)) {
      sanitised[name] = anonymiseExceptions(value as Properties[])
    } else if (PERSON_PROPERTY_BAGS.includes(name) && value !== null && typeof value === 'object') {
      sanitised[name] = sanitiseProperties(router, value as Properties)
    } else if (URL_PROPERTY.test(name) && typeof value === 'string') {
      sanitised[name] = sanitiseUrl(router, value)
    } else {
      sanitised[name] = value
    }
  }
  return sanitised
}

export function sanitiseEvent(router: Router, event: CaptureResult): CaptureResult {
  return {
    ...event,
    properties: sanitiseProperties(router, event.properties),
    ...(event.$set === undefined ? {} : { $set: sanitiseProperties(router, event.$set) }),
    ...(event.$set_once === undefined ? {} : { $set_once: sanitiseProperties(router, event.$set_once) }),
  }
}
