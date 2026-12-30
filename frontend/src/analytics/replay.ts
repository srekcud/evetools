import type { Router } from 'vue-router'
import type { SessionRecordingOptions } from 'posthog-js'
import { sanitiseUrl, scrubIds } from '@/analytics/urls'

const READABLE_ATTRIBUTES = /^(title|alt|value|placeholder|label|content|download|aria-label|aria-description|aria-valuetext|aria-roledescription|data-.+)$/i
const IMAGE_ATTRIBUTES = /^(src|srcset|style)$/i
const LINK_ATTRIBUTES = /^(href|xlink:href|action)$/i
const REFERENCE_ATTRIBUTES = /^(id|for|name|aria-controls|aria-labelledby|aria-describedby)$/i
const EVE_ENTITY_IMAGE = /(images\.evetech\.net\/(?:characters|corporations|alliances)\/)\d+/g
const GENERIC_EVE_IMAGE_ID = '1'

function anonymiseEntityImages(value: string): string {
  return value.replace(EVE_ENTITY_IMAGE, `$1${GENERIC_EVE_IMAGE_ID}`)
}

export function replayOptions(sanitiseAddress: (url: string) => string): SessionRecordingOptions {
  return {
    maskAllInputs: true,
    maskTextSelector: '*',
    maskAttributeFn: (name, value, element) => {
      if (READABLE_ATTRIBUTES.test(name)) return '*'.repeat(value.length)
      if (IMAGE_ATTRIBUTES.test(name)) return anonymiseEntityImages(value)
      if (LINK_ATTRIBUTES.test(name)) return element?.tagName === 'A' ? sanitiseAddress(value) : anonymiseEntityImages(value)
      if (REFERENCE_ATTRIBUTES.test(name)) return scrubIds(value)
      return value
    },
    maskCapturedNetworkRequestFn: request => ({ ...request, name: sanitiseAddress(request.name) }),
    recordHeaders: false,
    recordBody: false,
    captureCanvas: { recordCanvas: false },
  }
}

export function routerAddressSanitiser(router: () => Router | null): (url: string) => string {
  return url => {
    const appRouter = router()
    return appRouter === null ? '' : scrubIds(sanitiseUrl(appRouter, url))
  }
}
