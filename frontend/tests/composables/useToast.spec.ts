import { useAnnouncer } from '@/composables/useAnnouncer'
import { useToast } from '@/composables/useToast'

const AUTO_CLOSE_MS = 3500
const FADE_OUT_MS = 300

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

  it('closes an error toast by itself after the auto-close delay, as before', () => {
    const { showToast, toasts } = useToast()

    showToast('Save failed', 'error')
    vi.advanceTimersByTime(AUTO_CLOSE_MS + FADE_OUT_MS)

    expect(toasts.value).toEqual([])
  })

  it('removes a toast once dismissed', () => {
    const { showToast, toasts, dismissToast } = useToast()

    showToast('Save failed', 'error')
    dismissToast(toasts.value[0].id)
    vi.advanceTimersByTime(FADE_OUT_MS)

    expect(toasts.value).toEqual([])
  })

  it('ignores the dismissal of an unknown toast', () => {
    const { showToast, toasts, dismissToast } = useToast()
    showToast('Save failed', 'error')

    dismissToast(-1)
    vi.advanceTimersByTime(FADE_OUT_MS)

    expect(toasts.value.map(toast => toast.message)).toEqual(['Save failed'])
  })
})
