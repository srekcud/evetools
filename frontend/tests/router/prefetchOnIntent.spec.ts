import { createMemoryHistory, createRouter, type Router } from 'vue-router'
import { prefetchRouteChunksOnIntent } from '@/router/prefetchOnIntent'

const view = { template: '<div />' }

let loadAssets: ReturnType<typeof vi.fn>
let loadHelp: ReturnType<typeof vi.fn>
let router: Router
let stop: () => void

function linkTo(markup: string): HTMLElement {
  document.body.innerHTML = markup
  return document.body.querySelector('[data-target]') as HTMLElement
}

beforeEach(() => {
  loadAssets = vi.fn(() => Promise.resolve(view))
  loadHelp = vi.fn(() => Promise.reject(new Error('gone')))
  router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: view },
      { path: '/assets', component: loadAssets },
      { path: '/help', component: loadHelp },
    ],
  })
  stop = prefetchRouteChunksOnIntent(router)
})

afterEach(() => {
  stop()
  document.body.innerHTML = ''
})

describe('route chunk prefetch', () => {
  it.each(['pointerover', 'focusin'])('loads the chunk of the hovered or focused link on %s', (event) => {
    linkTo('<a href="/assets?view=types"><span data-target>Assets</span></a>')
      .dispatchEvent(new Event(event, { bubbles: true }))

    expect(loadAssets).toHaveBeenCalled()
  })

  it.each([
    ['an external link', '<a data-target href="https://example.com/assets">x</a>'],
    ['a protocol relative link', '<a data-target href="//example.com/assets">x</a>'],
    ['an in-page anchor', '<a data-target href="#assets">x</a>'],
    ['a button', '<button data-target>x</button>'],
  ])('ignores %s', (_name, markup) => {
    linkTo(markup).dispatchEvent(new Event('pointerover', { bubbles: true }))

    expect(loadAssets).not.toHaveBeenCalled()
  })

  it('logs a chunk that cannot be loaded and leaves navigation to report it', async () => {
    const warning = vi.spyOn(console, 'warn').mockImplementation(() => {})

    linkTo('<a data-target href="/help">Help</a>').dispatchEvent(new Event('focusin', { bubbles: true }))

    await vi.waitFor(() => expect(warning).toHaveBeenCalled())
  })
})
