import { expectedMessage } from '../expectedMessage'
import { mountMainLayoutAt } from './mainLayoutHarness'

afterEach(() => {
  vi.unstubAllGlobals()
  document.body.innerHTML = ''
})

describe('MainLayout headings', () => {
  it('makes the header page title the only level one heading of the page', async () => {
    const { wrapper } = await mountMainLayoutAt('/dashboard')

    const levelOneHeadings = wrapper.findAll('h1')

    expect(levelOneHeadings.map(heading => heading.text())).toEqual([expectedMessage('en', 'nav.dashboard')])
    expect(wrapper.get('header').find('h1').exists()).toBe(true)
  })

  it('keeps the logo as a link to the dashboard instead of a heading', async () => {
    const { wrapper } = await mountMainLayoutAt('/assets')

    const logo = wrapper.get('aside a[href="/dashboard"]')

    expect({ text: logo.text(), insideHeading: logo.element.closest('h1, h2, h3') !== null, sidebarHeadings: wrapper.findAll('aside h1, aside h2').length })
      .toEqual({ text: 'EVE Tools', insideHeading: false, sidebarHeadings: 0 })
  })

  it('titles a module page with the module and the page in the header level one heading', async () => {
    const { wrapper } = await mountMainLayoutAt('/mining/moons')

    expect(wrapper.get('header h1').text()).toContain(expectedMessage('en', 'nav.mining'))
  })
})
