import { enableAutoUnmount, mount } from '@vue/test-utils'
import { nextTick } from 'vue'
import LiveAnnouncer from '@/components/common/LiveAnnouncer.vue'
import { useAnnouncer } from '@/composables/useAnnouncer'

const POLITE_REGION = '[role="status"][aria-live="polite"]'
const ASSERTIVE_REGION = '[role="alert"][aria-live="assertive"]'

enableAutoUnmount(afterEach)

describe('LiveAnnouncer', () => {
  it('renders one polite and one assertive atomic region that are always present', () => {
    const wrapper = mount(LiveAnnouncer)

    expect({
      polite: wrapper.find(POLITE_REGION).attributes('aria-atomic'),
      assertive: wrapper.find(ASSERTIVE_REGION).attributes('aria-atomic'),
    }).toEqual({ polite: 'true', assertive: 'true' })
  })

  it('hides both regions visually so they are only read by assistive technologies', () => {
    const wrapper = mount(LiveAnnouncer)

    expect({
      polite: wrapper.get(POLITE_REGION).classes(),
      assertive: wrapper.get(ASSERTIVE_REGION).classes(),
    }).toEqual({ polite: expect.arrayContaining(['sr-only']), assertive: expect.arrayContaining(['sr-only']) })
  })

  it('puts a polite announcement in the polite region and an assertive one in the alert region', async () => {
    const wrapper = mount(LiveAnnouncer)
    const { announce } = useAnnouncer()

    announce('Character assets sync finished.')
    announce('Wallet transactions sync failed.', 'assertive')
    await nextTick()

    expect({
      polite: wrapper.get(POLITE_REGION).text(),
      assertive: wrapper.get(ASSERTIVE_REGION).text(),
    }).toEqual({ polite: 'Character assets sync finished.', assertive: 'Wallet transactions sync failed.' })
  })
})
