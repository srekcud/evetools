import { useClipboardCopy } from '@/composables/useClipboardCopy'
import { useToast } from '@/composables/useToast'

const COPY_REFUSED = 'The clipboard refused the copy: select the text and copy it by hand.'

function stubClipboard(writeText: (text: string) => Promise<void>) {
  const spy = vi.fn(writeText)
  Object.defineProperty(navigator, 'clipboard', { value: { writeText: spy }, configurable: true })
  return spy
}

function shownToasts() {
  return useToast().toasts.value.map(({ message, type }) => ({ message, type }))
}

beforeEach(() => {
  vi.useFakeTimers()
  useToast().toasts.value = []
})

afterEach(() => {
  useToast().toasts.value = []
  vi.useRealTimers()
})

describe('useClipboardCopy', () => {
  it('writes the text, toasts the success message and answers true once the write resolved', async () => {
    const writeText = stubClipboard(async () => undefined)

    const copied = await useClipboardCopy().copyText('Tritanium\t100', 'Multibuy copied')

    expect({ copied, written: writeText.mock.calls, toasts: shownToasts() }).toEqual({
      copied: true,
      written: [['Tritanium\t100']],
      toasts: [{ message: 'Multibuy copied', type: 'success' }],
    })
  })

  it('toasts the failure and answers false when the browser refuses the write', async () => {
    stubClipboard(() => Promise.reject(new DOMException('denied', 'NotAllowedError')))

    const copied = await useClipboardCopy().copyText('Tritanium\t100', 'Multibuy copied')

    expect({ copied, toasts: shownToasts() }).toEqual({
      copied: false,
      toasts: [{ message: COPY_REFUSED, type: 'error' }],
    })
  })

  it('does not toast the success before the write has resolved', async () => {
    let finishWrite: () => void = () => undefined
    stubClipboard(() => new Promise<void>((resolve) => { finishWrite = resolve }))

    const pending = useClipboardCopy().copyText('Tritanium\t100', 'Multibuy copied')
    const toastsWhileWriting = shownToasts()
    finishWrite()
    await pending

    expect({ toastsWhileWriting, toastsAfter: shownToasts() }).toEqual({
      toastsWhileWriting: [],
      toastsAfter: [{ message: 'Multibuy copied', type: 'success' }],
    })
  })
})
