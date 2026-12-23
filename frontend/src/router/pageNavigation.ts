import { nextTick } from 'vue'
import type { RouteLocationNormalizedLoaded } from 'vue-router'
import { useAnnouncer } from '@/composables/useAnnouncer'
import { allNavEntries, adminNavItem, isNavItemActive, pageOfPath } from '@/constants/sidebarNavigation'
import { i18n } from '@/i18n'

declare module 'vue-router' {
  interface RouteMeta {
    titleKey?: string
  }
}

export const MAIN_AREA_ID = 'main'

const APPLICATION_NAME = 'EVE Tools'
const TITLE_SEPARATOR = ' › '
const DOCUMENT_TITLE_SEPARATOR = ' · '

type Translate = (key: string) => string
type TitledRoute = Pick<RouteLocationNormalizedLoaded, 'path' | 'meta'>

export function pageTitleOf(route: TitledRoute, t: Translate): string {
  if (route.meta.titleKey !== undefined) {
    return t(route.meta.titleKey)
  }
  const activeModule = allNavEntries.find(module => isNavItemActive(module, route.path))
  if (activeModule !== undefined) {
    const activePage = pageOfPath(activeModule, route.path)
    return activePage === undefined ? t(activeModule.labelKey) : `${t(activeModule.labelKey)}${TITLE_SEPARATOR}${t(activePage.labelKey)}`
  }
  if (route.path === adminNavItem.route) {
    return t(adminNavItem.labelKey)
  }
  return t('nav.dashboard')
}

export function applyDocumentTitle(route: TitledRoute): void {
  document.title = `${pageTitleOf(route, i18n.global.t)}${DOCUMENT_TITLE_SEPARATOR}${APPLICATION_NAME}`
}

export async function announcePageAndFocusMain(route: TitledRoute): Promise<void> {
  useAnnouncer().announce(pageTitleOf(route, i18n.global.t))
  await nextTick()
  const main = document.getElementById(MAIN_AREA_ID)
  if (main === null) {
    return
  }
  main.scrollTop = 0
  main.focus({ preventScroll: true })
}
