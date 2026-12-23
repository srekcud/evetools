import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import LoadingOverlay from '@/components/common/LoadingOverlay.vue'
import en from '@/i18n/locales/en.json'

const OVERLAY = '[data-testid="loading-overlay"]'
const CONTENT = '[data-testid="reloaded-content"]'
const CUSTOM_LABEL = 'Refreshing the stockpile'

function mountOverlay(props: { loading: boolean, label?: string }) {
  return mount(LoadingOverlay, {
    props,
    slots: { default: '<p data-testid="reloaded-content">Previous rows</p>' },
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })] },
  })
}

enableAutoUnmount(afterEach)

describe('LoadingOverlay', () => {
  it('keeps the content mounted under a veil with the default label while loading', () => {
    const localeLabel = (en as { common: { loadingOverlay?: { label?: string } } }).common.loadingOverlay?.label

    const wrapper = mountOverlay({ loading: true })

    expect(localeLabel).toBeTypeOf('string')
    expect(wrapper.get(CONTENT).text()).toBe('Previous rows')
    expect(wrapper.attributes('aria-busy')).toBe('true')
    expect(wrapper.get(OVERLAY).text()).toBe(localeLabel)
    expect(wrapper.find('[role="status"]').exists()).toBe(true)
    expect(wrapper.get(CONTENT).element.closest('.pointer-events-none')).not.toBeNull()
  })

  it('shows no veil and leaves the content reachable when not loading', () => {
    const wrapper = mountOverlay({ loading: false })

    expect(wrapper.get(CONTENT).text()).toBe('Previous rows')
    expect(wrapper.attributes('aria-busy')).toBe('false')
    expect(wrapper.find(OVERLAY).exists()).toBe(false)
    expect(wrapper.find('[role="status"]').exists()).toBe(false)
    expect(wrapper.get(CONTENT).element.closest('.pointer-events-none')).toBeNull()
  })

  it('shows the given label instead of the default one', () => {
    const wrapper = mountOverlay({ loading: true, label: CUSTOM_LABEL })

    expect(wrapper.get(OVERLAY).text()).toBe(CUSTOM_LABEL)
  })

  it('stops the spinner turning under reduced motion', () => {
    const wrapper = mountOverlay({ loading: true })

    const spinners = wrapper.get(OVERLAY).findAll('svg')

    expect(spinners).toHaveLength(1)
    expect(spinners[0].classes()).toContain('motion-reduce:animate-none')
  })
})
