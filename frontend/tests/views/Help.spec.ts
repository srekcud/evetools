import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import { createRouter, createWebHistory } from 'vue-router'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import Help from '@/views/Help.vue'
import { useAuthStore } from '@/stores/auth'
import { expectedMessage } from '../expectedMessage'

const loadHelp = vi.hoisted(() => ({ language: vi.fn(), catalog: {} as Record<string, unknown> }))

vi.mock('@/help/helpCatalog', async importOriginal => {
  const original = await importOriginal<typeof import('@/help/helpCatalog')>()
  loadHelp.catalog = original.buildHelpCatalog({
    './fr/playbooks/industry-structures.md': '# Configurer ses structures industrielles\n\nTexte du guide en français.\n\n## Ajouter une structure\n\nÉtapes en français.',
    './en/playbooks/industry-structures.md': '# Configuring your industry structures\n\nGuide text in English.\n\n## Add a structure\n\nSteps in English.',
    './fr/limits/esi-delay.md': '# Délai de l\'ESI\n\nTexte.',
    './en/limits/esi-delay.md': '# ESI delay\n\nText.',
  })
  return { ...original, loadLanguageCatalog: loadHelp.language }
})

beforeEach(() => {
  loadHelp.language.mockReset()
  loadHelp.language.mockImplementation(async (language: string) => loadHelp.catalog[language])
})

const STORED_USER = { id: 'user-1', authStatus: 'ok', mainCharacter: null, characters: [], corporationId: 1, corporationName: 'Corp' }
const MAIN_LAYOUT_STUB = { template: '<div data-testid="main-layout"><slot /></div>' }
const SECTIONS = ['faq', 'playbooks', 'calculations', 'data', 'limits']
const INDUSTRY_STRUCTURES_PAGE = 'playbooks/industry-structures'
const TITLES = {
  fr: { structures: 'Configurer ses structures industrielles', delay: 'Délai de l\'ESI' },
  en: { structures: 'Configuring your industry structures', delay: 'ESI delay' },
}

async function mountHelpAt(path: string, locale: 'fr' | 'en', options: { signedIn?: boolean, visited?: string[] } = {}) {
  const pinia = createPinia()
  setActivePinia(pinia)
  if (options.signedIn === true) {
    const authStore = useAuthStore()
    authStore.token = 'valid-token'
    authStore.user = STORED_USER
  }
  window.history.replaceState(null, '', '/')
  const router = createRouter({
    history: createWebHistory(),
    routes: [
      { path: '/', component: { template: '<div />' } },
      { path: '/help', name: 'help', component: Help },
    ],
  })
  for (const visited of options.visited ?? []) await router.push(visited)
  await router.push(path)
  await router.isReady()
  const i18n = createI18n({ legacy: false, locale, messages: { fr, en } })
  const wrapper = mount(Help, { attachTo: document.body, global: { plugins: [pinia, i18n, router], stubs: { MainLayout: MAIN_LAYOUT_STUB } } })
  await flushPromises()
  return { wrapper, i18n }
}

function sectionTitles(locale: 'fr' | 'en'): string[] {
  return SECTIONS.map(section => expectedMessage(locale, `help.sections.${section}.title`))
}

function expectIncreasing(positions: number[]): void {
  expect(positions.every(position => position >= 0)).toBe(true)
  expect(positions).toEqual([...positions].sort((first, second) => first - second))
}

function occurrencesOf(text: string, part: string): number {
  return text.split(part).length - 1
}

function decodedHrefs(wrapper: { findAll: (selector: string) => { attributes: (name: string) => string | undefined, text: () => string }[] }, hrefPart: string) {
  return wrapper.findAll('a')
    .map(link => ({ href: decodeURIComponent(link.attributes('href') ?? ''), text: link.text() }))
    .filter(link => link.href.includes(hrefPart))
}

afterEach(() => {
  document.body.innerHTML = ''
})

describe('Help view layout', () => {
  it('renders inside the main layout for a signed-in player, without the public header', async () => {
    const { wrapper } = await mountHelpAt('/help', 'en', { signedIn: true })

    expect(wrapper.find('[data-testid="main-layout"] h2').text()).toBe(expectedMessage('en', 'help.title'))
    expect(wrapper.find('h1').exists()).toBe(false)
    expect(wrapper.find('[data-testid="info-page-header"]').exists()).toBe(false)
  })

  it('renders in the public layout for a visitor, with a back link to the home page when the page was opened directly', async () => {
    const { wrapper } = await mountHelpAt('/help', 'en')

    const back = wrapper.get('[data-testid="info-page-back"]')
    expect(wrapper.find('[data-testid="main-layout"]').exists()).toBe(false)
    expect([back.element.tagName, back.attributes('href'), back.text()]).toEqual(['A', '/', expectedMessage('en', 'help.backToApp')])
  })

  it('goes back to the page the visitor came from instead of the home page', async () => {
    const { wrapper } = await mountHelpAt('/help', 'en', { visited: ['/'] })

    const back = wrapper.get('[data-testid="info-page-back"]')
    expect([back.element.tagName, back.text()]).toEqual(['BUTTON', expectedMessage('en', 'help.backToApp')])
  })
})

describe('Help view', () => {
  it('lowers the headings of a page by one level for a signed-in player, the layout header holding the level one heading', async () => {
    const { wrapper } = await mountHelpAt(`/help?page=${INDUSTRY_STRUCTURES_PAGE}`, 'en', { signedIn: true })

    expect(wrapper.findAll('h1').map(heading => heading.text())).toEqual([])
    expect(wrapper.findAll('h2').map(heading => heading.text())).toContain(TITLES.en.structures)
    expect(wrapper.findAll('h3').map(heading => heading.text())).toContain('Add a structure')
  })

  it('lists the five sections in order with their pages and the empty section text, in French', async () => {
    const { wrapper } = await mountHelpAt('/help', 'fr')

    const text = wrapper.text()
    const [faq, playbooks, calculations, data, limits] = sectionTitles('fr').map(title => text.indexOf(title))
    expectIncreasing([faq, playbooks, text.indexOf(TITLES.fr.structures), calculations, data, limits, text.indexOf(TITLES.fr.delay)])
    expect(decodedHrefs(wrapper, 'page=').map(link => link.href)).toEqual([`/help?page=${INDUSTRY_STRUCTURES_PAGE}`, '/help?page=limits/esi-delay'])
    expect(occurrencesOf(text, expectedMessage('fr', 'help.emptySection'))).toBe(3)
  })

  it('switches the index to English without reloading when the language changes', async () => {
    const { wrapper, i18n } = await mountHelpAt('/help', 'fr')

    i18n.global.locale.value = 'en'
    await flushPromises()

    const text = wrapper.text()
    const [faq, playbooks, calculations, data, limits] = sectionTitles('en').map(title => text.indexOf(title))
    expectIncreasing([faq, playbooks, text.indexOf(TITLES.en.structures), calculations, data, limits, text.indexOf(TITLES.en.delay)])
    expect(text).not.toContain(TITLES.fr.structures)
    expect(occurrencesOf(text, expectedMessage('en', 'help.emptySection'))).toBe(3)
  })

  it('shows the requested page with a title heading and a breadcrumb, then the other language on a language change', async () => {
    const { wrapper, i18n } = await mountHelpAt(`/help?page=${INDUSTRY_STRUCTURES_PAGE}`, 'fr')

    const frenchHeadings = wrapper.findAll('h1').map(heading => heading.text())
    expect(frenchHeadings).toContain(TITLES.fr.structures)
    expect(wrapper.text()).toContain('Texte du guide en français.')
    expect(wrapper.text()).toContain(expectedMessage('fr', 'help.sections.playbooks.title'))
    expect(decodedHrefs(wrapper, '/help').filter(link => link.href === '/help')).not.toEqual([])

    i18n.global.locale.value = 'en'
    await flushPromises()

    expect(wrapper.findAll('h1').map(heading => heading.text())).toContain(TITLES.en.structures)
    expect(wrapper.text()).toContain('Guide text in English.')
    expect(wrapper.text()).not.toContain('Texte du guide en français.')
  })

  it.each([
    'playbooks/nope',
    'unknown/industry-structures',
    'playbooks/..',
    '../playbooks/industry-structures',
  ])('shows the page not found message and a link to the index for the page %s', async page => {
    const { wrapper } = await mountHelpAt(`/help?page=${encodeURIComponent(page)}`, 'en')

    expect(wrapper.text()).toContain(expectedMessage('en', 'help.pageNotFound'))
    expect(decodedHrefs(wrapper, '/help').filter(link => link.href === '/help')).not.toEqual([])
    expect(wrapper.findAll('h1').map(heading => heading.text())).not.toContain(TITLES.en.structures)
  })
})

describe('Help view loading', () => {
  it('loads the help content of the active language only, the other one on a language change', async () => {
    const { i18n } = await mountHelpAt('/help', 'fr')

    expect(loadHelp.language.mock.calls.map(call => call[0])).toEqual(['fr'])

    i18n.global.locale.value = 'en'
    await flushPromises()

    expect(loadHelp.language.mock.calls.map(call => call[0])).toEqual(['fr', 'en'])
  })

  it('does not show the page not found message while the content is still loading', async () => {
    let finishLoading: (catalog: unknown) => void = () => {}
    loadHelp.language.mockImplementation(() => new Promise(resolve => { finishLoading = resolve }))

    const { wrapper } = await mountHelpAt(`/help?page=${INDUSTRY_STRUCTURES_PAGE}`, 'en')

    expect(wrapper.text()).not.toContain(expectedMessage('en', 'help.pageNotFound'))
    expect(wrapper.text()).not.toContain(TITLES.en.structures)

    finishLoading(loadHelp.catalog.en)
    await flushPromises()

    expect(wrapper.findAll('h1').map(heading => heading.text())).toContain(TITLES.en.structures)
  })

  it('keeps the language shown when an older load of the other language ends last', async () => {
    const resolvers: Record<string, (catalog: unknown) => void> = {}
    loadHelp.language.mockImplementation((language: string) => new Promise(resolve => { resolvers[language] = resolve }))

    const { wrapper, i18n } = await mountHelpAt('/help', 'fr')
    i18n.global.locale.value = 'en'
    await flushPromises()
    resolvers.en(loadHelp.catalog.en)
    await flushPromises()
    resolvers.fr(loadHelp.catalog.fr)
    await flushPromises()

    expect(wrapper.text()).toContain(TITLES.en.structures)
    expect(wrapper.text()).not.toContain(TITLES.fr.structures)
  })

  it('shows an error with the index text hidden when the content cannot be loaded', async () => {
    loadHelp.language.mockRejectedValue(new Error('chunk failed'))

    const { wrapper } = await mountHelpAt('/help', 'en')

    expect(wrapper.text()).toContain(expectedMessage('en', 'help.loadFailed'))
    expect(wrapper.text()).not.toContain(expectedMessage('en', 'help.emptySection'))
    expect(wrapper.text()).not.toContain(expectedMessage('en', 'help.pageNotFound'))
  })
})
