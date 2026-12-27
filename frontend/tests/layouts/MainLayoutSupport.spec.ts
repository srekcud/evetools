import { flushPromises } from '@vue/test-utils'
import { expectedMessage } from '../expectedMessage'
import { mountMainLayoutAt } from './mainLayoutHarness'

const REPOSITORY_URL = 'https://github.com/srekcud/evetools'
const NEW_ISSUE_URL = 'https://github.com/srekcud/evetools/issues/new/choose'
const AUTHOR_NAME = 'Srekcud Evetools'
const AUTHOR_ID = 4242

afterEach(() => {
  vi.unstubAllGlobals()
  document.body.innerHTML = ''
})

type Layout = Awaited<ReturnType<typeof mountMainLayoutAt>>['wrapper']

function buttonNamed(root: ParentNode, label: string): HTMLButtonElement | undefined {
  return Array.from(root.querySelectorAll('button')).find(button => button.textContent?.trim() === label)
}

function dialog(): HTMLElement | null {
  return document.body.querySelector('[role="dialog"][aria-modal="true"]')
}

async function click(button: HTMLButtonElement | undefined): Promise<void> {
  if (button === undefined) throw new Error('Button not found')
  button.click()
  await flushPromises()
}

async function openSupport(wrapper: Layout): Promise<HTMLElement> {
  await click(buttonNamed(wrapper.get('aside').element, expectedMessage('en', 'support.button')))
  const opened = dialog()
  if (opened === null) throw new Error('Support dialog not opened')
  return opened
}

function stubAuthorResolution(pilots: unknown[]) {
  const requests: [string, unknown][] = []
  vi.stubGlobal('fetch', vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
    const url = String(input)
    requests.push([url, init?.body ? JSON.parse(String(init.body)) : null])
    const body = url === '/api/intel/pilots/resolve' ? { pilots } : { success: true }
    return new Response(JSON.stringify(body), { status: 200 })
  }))
  return requests
}

function linksOf(root: ParentNode): [string | null, string | null, string | null][] {
  return Array.from(root.querySelectorAll('a[href^="https://github.com"]'))
    .map(link => [link.getAttribute('href'), link.getAttribute('target'), link.getAttribute('rel')])
}

describe('MainLayout support and GitHub links', () => {
  it('links the menu footer to the source code and the new issue page in a new tab', async () => {
    const { wrapper } = await mountMainLayoutAt('/dashboard')

    expect(linksOf(wrapper.get('aside').element)).toEqual([
      [REPOSITORY_URL, '_blank', 'noopener noreferrer'],
      [NEW_ISSUE_URL, '_blank', 'noopener noreferrer'],
    ])
  })

  it('keeps the release notes and help row below them', async () => {
    const { wrapper } = await mountMainLayoutAt('/dashboard')

    expect(wrapper.get('aside').text()).toContain(expectedMessage('en', 'header.releaseNotes'))
    expect(wrapper.find('aside a[href="/help"]').exists()).toBe(true)
  })

  it('opens the support window with the author name and the two GitHub links', async () => {
    const { wrapper } = await mountMainLayoutAt('/dashboard')

    const opened = await openSupport(wrapper)

    expect(opened.textContent).toContain(AUTHOR_NAME)
    expect(linksOf(opened)).toEqual([
      [NEW_ISSUE_URL, '_blank', 'noopener noreferrer'],
      [REPOSITORY_URL, '_blank', 'noopener noreferrer'],
    ])
  })

  it('closes the support window with Escape', async () => {
    const { wrapper } = await mountMainLayoutAt('/dashboard')
    await openSupport(wrapper)

    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    await flushPromises()

    expect(dialog()).toBeNull()
  })

  it('copies the author name to the clipboard', async () => {
    const writeText = vi.fn().mockResolvedValue(undefined)
    vi.stubGlobal('navigator', { ...navigator, clipboard: { writeText } })
    const { wrapper } = await mountMainLayoutAt('/dashboard')
    const opened = await openSupport(wrapper)

    await click(buttonNamed(opened, expectedMessage('en', 'support.copyName')))

    expect(writeText).toHaveBeenCalledWith(AUTHOR_NAME)
    expect(opened.textContent).toContain(expectedMessage('en', 'support.nameCopied'))
  })

  it('opens the author information window in game with the id resolved from the name', async () => {
    const { wrapper } = await mountMainLayoutAt('/dashboard')
    const opened = await openSupport(wrapper)
    const requests = stubAuthorResolution([{ name: AUTHOR_NAME, characterId: AUTHOR_ID }])

    await click(buttonNamed(opened, expectedMessage('en', 'support.openInGame')))

    expect(requests).toEqual([
      ['/api/intel/pilots/resolve', { names: [AUTHOR_NAME] }],
      ['/api/me/open-window/info', { targetId: AUTHOR_ID }],
    ])
  })

  it('says the window could not be opened when the name is not resolved', async () => {
    const { wrapper } = await mountMainLayoutAt('/dashboard')
    const opened = await openSupport(wrapper)
    const requests = stubAuthorResolution([])

    await click(buttonNamed(opened, expectedMessage('en', 'support.openInGame')))

    expect(requests.map(([url]) => url)).toEqual(['/api/intel/pilots/resolve'])
    expect(opened.textContent).toContain(expectedMessage('en', 'openWindow.error'))
  })
})
