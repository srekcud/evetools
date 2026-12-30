import type { RouteLocationMatched, Router } from 'vue-router'
import type { CaptureResult, Properties } from 'posthog-js'
import { anonymiseExceptions } from '@/analytics/exceptions'

const ID_PATTERN = /[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|\d{5,}/gi
const ABSOLUTE_OR_ROOTED_URL = /^(https?:\/\/|\/)/
const URL_PROPERTY = /(url|pathname|referrer)$/i
const TITLE_PROPERTY = /title$/i
const EXCEPTION_LIST_PROPERTY = '$exception_list'
const PERSON_PROPERTY_BAGS: readonly string[] = ['$set', '$set_once']
const UNKNOWN_ROUTE_NAME = 'not-found'

interface MatchedRoute {
  name?: unknown
  matched: RouteLocationMatched[]
}

export function scrubIds(text: string): string {
  return text.replace(ID_PATTERN, ':id')
}

export function routeTemplate(route: MatchedRoute): string | null {
  const record = route.matched.at(-1)
  if (record === undefined || route.name === UNKNOWN_ROUTE_NAME) return null
  return record.path.replace(/\([^)]*\)/g, '')
}

export function sanitiseUrl(router: Router, raw: string): string {
  if (!ABSOLUTE_OR_ROOTED_URL.test(raw)) return raw
  const url = new URL(raw, window.location.origin)
  const template = url.origin === window.location.origin ? routeTemplate(router.resolve(url.pathname)) : null
  const path = template ?? scrubIds(url.pathname)
  return raw.startsWith('/') ? path : `${url.origin}${path}`
}

function sanitiseProperties(router: Router, properties: Properties): Properties {
  const sanitised: Properties = {}
  for (const [name, value] of Object.entries(properties)) {
    if (TITLE_PROPERTY.test(name)) continue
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
