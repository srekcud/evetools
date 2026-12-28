import { mount } from '@vue/test-utils'
import LoadingSkeleton from '@/components/common/LoadingSkeleton.vue'

const AFTER_DELAY_MS = 150

beforeEach(() => vi.useFakeTimers())
afterEach(() => vi.useRealTimers())

const skeleton = (shape: 'rows' | 'cards') => mount(LoadingSkeleton, { props: { shape, count: 3, label: 'Loading assets' } })

describe('loading skeleton', () => {
  it.each(['rows', 'cards'] as const)('draws the %s only after a short delay', async (shape) => {
    const wrapper = skeleton(shape)

    await vi.advanceTimersByTimeAsync(AFTER_DELAY_MS - 1)
    expect(wrapper.findAll('[data-testid="skeleton-block"]')).toHaveLength(0)

    await vi.advanceTimersByTimeAsync(1)
    expect(wrapper.findAll('[data-testid="skeleton-block"]')).toHaveLength(3)
  })

  it('says what is loading from the start', () => {
    expect(skeleton('rows').get('[role="status"]').text()).toBe('Loading assets')
  })
})
