import type { Router } from 'vue-router'
import { warmRead } from '@/services/warmReads'
import { WARMED_READS } from '@/router/warmedReads'

const INTENT_EVENTS = ['pointerover', 'focusin'] as const

type ChunkLoader = () => Promise<unknown>

function internalPathOf(event: Event): string | null {
  const link = event.target instanceof Element ? event.target.closest('a[href]') : null
  const href = link?.getAttribute('href')
  return href && href.startsWith('/') && !href.startsWith('//') ? href : null
}

export function prefetchRouteChunksOnIntent(router: Router): () => void {
  function prefetch(event: Event): void {
    const path = internalPathOf(event)
    if (path === null) return

    const target = router.resolve(path)

    target.matched
      .flatMap(record => Object.values(record.components ?? {}))
      .filter((component): component is ChunkLoader => typeof component === 'function')
      .forEach((load) => {
        load().catch((error: unknown) => console.warn('Could not prefetch the page:', error))
      })

    if (typeof target.name === 'string' && target.name !== router.currentRoute.value.name) {
      WARMED_READS[target.name]?.forEach(warmRead)
    }
  }

  INTENT_EVENTS.forEach(event => document.addEventListener(event, prefetch))
  return () => INTENT_EVENTS.forEach(event => document.removeEventListener(event, prefetch))
}
