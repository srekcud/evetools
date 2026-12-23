import { useClipboardCopy } from '@/composables/useClipboardCopy'
import { useAnnouncer } from '@/composables/useAnnouncer'
import { useToast } from '@/composables/useToast'

const COPY_REFUSED = 'The clipboard refused the copy: select the text and copy it by hand.'

function stubClipboard(writeText: (text: string) => Promise<void>) {
  const spy = vi.fn(writeText)
  Object.defineProperty(navigator, 'clipboard', { value: { writeText: spy }, configurable: true })
  return spy
}

function announcements() {
  const { politeMessage, assertiveMessage } = useAnnouncer()
  return { polite: politeMessage.value, assertive: assertiveMessage.value }
}

beforeEach(() => {
  useToast().toasts.value = []
  useAnnouncer().politeMessage.value = ''
  useAnnouncer().assertiveMessage.value = ''
})

afterEach(() => {
  useToast().toasts.value = []
})

describe('useClipboardCopy', () => {
  it('writes the text, announces the success message and answers true once the write resolved', async () => {
    const writeText = stubClipboard(async () => undefined)

    const copied = await useClipboardCopy().copyText('Tritanium\t100', 'Multibuy copied')

    expect({ copied, written: writeText.mock.calls, announced: announcements() }).toEqual({
      copied: true,
      written: [['Tritanium\t100']],
      announced: { polite: 'Multibuy copied', assertive: '' },
    })
  })

  it('announces the failure assertively and answers false when the browser refuses the write', async () => {
    stubClipboard(() => Promise.reject(new DOMException('denied', 'NotAllowedError')))

    const copied = await useClipboardCopy().copyText('Tritanium\t100', 'Multibuy copied')

    expect({ copied, announced: announcements() }).toEqual({
      copied: false,
      announced: { polite: '', assertive: COPY_REFUSED },
    })
  })

  it('does not announce the success before the write has resolved', async () => {
    let finishWrite: () => void = () => undefined
    stubClipboard(() => new Promise<void>((resolve) => { finishWrite = resolve }))

    const pending = useClipboardCopy().copyText('Tritanium\t100', 'Multibuy copied')
    const whileWriting = announcements().polite
    finishWrite()
    await pending

    expect({ whileWriting, after: announcements().polite }).toEqual({ whileWriting: '', after: 'Multibuy copied' })
  })

  it('shows no toast, as before the live announcer', async () => {
    stubClipboard(async () => undefined)

    await useClipboardCopy().copyText('Tritanium\t100', 'Multibuy copied')

    expect(useToast().toasts.value).toEqual([])
  })
})
