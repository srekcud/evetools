import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { useAnnouncer } from '@/composables/useAnnouncer'
import { i18n } from '@/i18n'
import router from '@/router'
import { expectedMessage } from '../expectedMessage'

const SIGNED_IN_USER = { id: 'user-1', authStatus: 'ok', mainCharacter: null, characters: [], corporationId: 1, corporationName: 'Corp' }
const TITLE_SUFFIX = 'EVE Tools'
const SCROLLED_OFFSET = 240

function pageTitle(key: string, locale: 'en' | 'fr' = 'en'): string {
  return `${expectedMessage(locale, key)} · ${TITLE_SUFFIX}`
}

function mainArea(): HTMLElement {
  const main = document.getElementById('main')
  if (main === null) {
    throw new Error('main area missing from the test document')
  }
  return main
}

async function navigateTo(location: Parameters<typeof router.push>[0]): Promise<void> {
  await router.push(location)
  await flushPromises()
}

beforeAll(() => {
  vi.setConfig({ testTimeout: 30000 })
})

beforeEach(async () => {
  localStorage.clear()
  setActivePinia(createPinia())
  i18n.global.locale.value = 'en'
  vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify(SIGNED_IN_USER))))
  document.body.innerHTML = '<button id="elsewhere">elsewhere</button><main id="main" tabindex="-1"></main>'
  await navigateTo('/legal')
})

afterEach(() => {
  vi.unstubAllGlobals()
  i18n.global.locale.value = 'en'
})

describe('page title on route change', () => {
  it.each([
    ['the legal page', '/legal', 'pageTitles.legal'],
    ['the login page', '/login', 'pageTitles.login'],
    ['an unknown address', '/does/not/exist', 'notFound.title'],
    ['a shared appraisal', '/appraisal/shared/abc123', 'pageTitles.sharedAppraisal'],
  ])('puts %s in the document title', async (_case, path, titleKey) => {
    await navigateTo(path)

    expect(document.title).toBe(pageTitle(titleKey))
  })

  it('titles a module page with the module then the page, as the header does', async () => {
    localStorage.setItem('jwt_token', 'valid-token')

    await navigateTo('/industry/projects')

    expect(document.title).toBe(`${expectedMessage('en', 'nav.industry')} › ${expectedMessage('en', 'nav.projects')} · ${TITLE_SUFFIX}`)
  })

  it('follows the interface language', async () => {
    i18n.global.locale.value = 'fr'

    await navigateTo('/login')

    expect(document.title).toBe(pageTitle('pageTitles.login', 'fr'))
  })

  it('retitles the current page when the language changes without a navigation', async () => {
    await navigateTo('/login')

    i18n.global.locale.value = 'fr'
    await flushPromises()

    expect(document.title).toBe(pageTitle('pageTitles.login', 'fr'))
  })
})

describe('announcement and focus on route change', () => {
  it('announces the new page title without the application suffix', async () => {
    await navigateTo('/login')

    expect(useAnnouncer().politeMessage.value).toBe(expectedMessage('en', 'pageTitles.login'))
  })

  it('moves the focus to the main area and scrolls it back to the top', async () => {
    mainArea().scrollTop = SCROLLED_OFFSET

    await navigateTo('/login')

    expect({ focusedId: document.activeElement?.id, scrollTop: mainArea().scrollTop }).toEqual({ focusedId: 'main', scrollTop: 0 })
  })

  it('leaves the focus and the scroll alone when only the query changes on the same page', async () => {
    await navigateTo('/login')
    document.getElementById('elsewhere')?.focus()
    mainArea().scrollTop = SCROLLED_OFFSET

    await navigateTo({ path: '/login', query: { section: 'faq' } })

    expect({ focusedId: document.activeElement?.id, scrollTop: mainArea().scrollTop }).toEqual({ focusedId: 'elsewhere', scrollTop: SCROLLED_OFFSET })
  })

  it('does not announce a navigation that stays on the same page', async () => {
    await navigateTo('/login')
    const { announce } = useAnnouncer()
    announce('previous message')

    await navigateTo({ path: '/login', query: { section: 'faq' } })

    expect(useAnnouncer().politeMessage.value).toBe('previous message')
  })
})
