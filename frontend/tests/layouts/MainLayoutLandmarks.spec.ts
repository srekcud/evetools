import { expectedMessage } from '../expectedMessage'
import { mountMainLayoutAt } from './mainLayoutHarness'

afterEach(() => {
  vi.unstubAllGlobals()
  document.body.innerHTML = ''
})

describe('MainLayout landmarks and skip link', () => {
  it('starts with a skip link to the main area that is hidden until it is focused', async () => {
    const { wrapper } = await mountMainLayoutAt('/dashboard')

    const first = wrapper.element.firstElementChild as HTMLAnchorElement

    expect({ tag: first.tagName, href: first.getAttribute('href'), label: first.textContent?.trim(), hiddenUntilFocus: first.classList.contains('sr-only') && first.className.includes('focus:not-sr-only') })
      .toEqual({ tag: 'A', href: '#main', label: expectedMessage('en', 'a11y.skipToContent'), hiddenUntilFocus: true })
  })

  it('moves the focus to the main area when the skip link is used', async () => {
    const { wrapper } = await mountMainLayoutAt('/dashboard')

    await wrapper.get('a[href="#main"]').trigger('click')

    expect(document.activeElement).toBe(wrapper.get('main').element)
  })

  it('makes the main area focusable by script and keeps focused content clear of the sticky selection bars', async () => {
    const { wrapper } = await mountMainLayoutAt('/dashboard')

    const main = wrapper.get('main')

    expect({ id: main.attributes('id'), tabindex: main.attributes('tabindex'), clearsStickyBars: main.classes('scroll-pt-14') })
      .toEqual({ id: 'main', tabindex: '-1', clearsStickyBars: true })
  })

  it('keeps the header out of the main area so it is the page banner', async () => {
    const { wrapper } = await mountMainLayoutAt('/dashboard')

    const header = wrapper.get('header').element

    expect({ insideMain: header.closest('main') !== null, bannerRole: header.getAttribute('role') })
      .toEqual({ insideMain: false, bannerRole: null })
  })

  it('names the sidebar navigation and every other navigation landmark', async () => {
    const { wrapper } = await mountMainLayoutAt('/dashboard')

    const navigationLabels = wrapper.findAll('nav').map(navigation => navigation.attributes('aria-label'))

    expect(navigationLabels[0]).toBe(expectedMessage('en', 'nav.main'))
    expect(navigationLabels.every(label => label !== undefined && label !== '')).toBe(true)
  })

  it('keeps the main area focusable styling free of a visible outline when focused by script', async () => {
    const { wrapper } = await mountMainLayoutAt('/dashboard')

    expect(wrapper.get('main').classes()).toContain('focus:outline-none')
  })
})
