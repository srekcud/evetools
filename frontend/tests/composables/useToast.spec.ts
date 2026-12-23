import { useAnnouncer } from '@/composables/useAnnouncer'
import { useToast } from '@/composables/useToast'

const AUTO_CLOSE_MS = 3500
const FADE_OUT_MS = 300
const LONG_WAIT_MS = 60_000

function clearToasts(): void {
  const { toasts, dismissToast } = useToast()
  toasts.value.map(toast => toast.id).forEach(id => dismissToast?.(id))
  toasts.value = []
}

beforeEach(() => {
  vi.useFakeTimers()
  clearToasts()
})

afterEach(() => {
  clearToasts()
  vi.useRealTimers()
})

describe('useToast', () => {
  it('announces a success politely and an error assertively', () => {
    const { showToast } = useToast()

    showToast('Project saved', 'success')
    showToast('Save failed', 'error')

    expect({
      polite: useAnnouncer().politeMessage.value,
      assertive: useAnnouncer().assertiveMessage.value,
    }).toEqual({ polite: 'Project saved', assertive: 'Save failed' })
  })

  it('closes a success toast by itself after the auto-close delay', () => {
    const { showToast, toasts } = useToast()

    showToast('Project saved', 'success')
    vi.advanceTimersByTime(AUTO_CLOSE_MS + FADE_OUT_MS)

    expect(toasts.value).toEqual([])
  })

  it('closes a warning toast by itself after the auto-close delay', () => {
    const { showToast, toasts } = useToast()

    showToast('Partial result', 'warning')
    vi.advanceTimersByTime(AUTO_CLOSE_MS + FADE_OUT_MS)

    expect(toasts.value).toEqual([])
  })

  it('keeps an error toast until it is dismissed', () => {
    const { showToast, toasts, dismissToast } = useToast()

    showToast('Save failed', 'error')
    vi.advanceTimersByTime(LONG_WAIT_MS)
    const stillThere = toasts.value.map(toast => toast.message)
    dismissToast(toasts.value[0].id)
    vi.advanceTimersByTime(FADE_OUT_MS)

    expect({ stillThere, afterDismiss: toasts.value }).toEqual({ stillThere: ['Save failed'], afterDismiss: [] })
  })

  it('ignores the dismissal of an unknown toast', () => {
    const { showToast, toasts, dismissToast } = useToast()
    showToast('Save failed', 'error')

    dismissToast(-1)
    vi.advanceTimersByTime(FADE_OUT_MS)

    expect(toasts.value.map(toast => toast.message)).toEqual(['Save failed'])
  })
})

describe('useToast with an action', () => {
  const ACTION_AUTO_CLOSE_MS = 8000

  it('keeps a toast that carries an action beyond the usual delay and closes it after the longer one', () => {
    const { showToast, toasts } = useToast()

    showToast('Job unlinked', 'success', { action: { label: 'Undo', run: vi.fn() } })
    vi.advanceTimersByTime(AUTO_CLOSE_MS + FADE_OUT_MS)
    const afterUsualDelay = toasts.value.map(toast => toast.message)
    vi.advanceTimersByTime(ACTION_AUTO_CLOSE_MS)

    expect({ afterUsualDelay, afterLongDelay: toasts.value }).toEqual({ afterUsualDelay: ['Job unlinked'], afterLongDelay: [] })
  })

  it('exposes the label and the callback of the action on the toast', () => {
    const { showToast, toasts } = useToast()
    const run = vi.fn()

    showToast('Job unlinked', 'success', { action: { label: 'Undo', run } })

    expect(toasts.value[0].action).toEqual({ label: 'Undo', run })
  })
})
