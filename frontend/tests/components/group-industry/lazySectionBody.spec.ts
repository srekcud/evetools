import { flushPromises, mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import { defineComponent, h } from 'vue'
import en from '@/i18n/locales/en.json'
import { lazySectionBody } from '@/components/group-industry/detail/lazySectionBody'
import { deferred } from '../../deferred'

const LOADED_BODY = defineComponent({ render: () => h('div', { 'data-testid': 'loaded-body' }, 'Loaded body') })

function mountLazyBody(loader: () => Promise<unknown>) {
  const LazyBody = lazySectionBody(loader as never)
  return mount(defineComponent({ render: () => h(LazyBody) }), {
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })] },
  })
}

describe('lazy section body', () => {
  it('shows the loading skeleton while the module loads, then the body', async () => {
    const module = deferred<unknown>()
    const wrapper = mountLazyBody(() => module.promise)
    await flushPromises()

    expect(wrapper.find('[data-testid="section-body-loading"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="loaded-body"]').exists()).toBe(false)

    module.resolve({ __esModule: true, default: LOADED_BODY })
    await flushPromises()

    expect(wrapper.find('[data-testid="section-body-loading"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="loaded-body"]').exists()).toBe(true)
  })

  it('tells the player when the module cannot be loaded', async () => {
    const wrapper = mountLazyBody(() => Promise.reject(new Error('Failed to fetch dynamically imported module')))
    await flushPromises()

    const error = wrapper.find('[data-testid="section-body-error"]')
    expect(error.attributes('role')).toBe('alert')
    expect(error.text()).toBe('This section could not be loaded. Reload the page to try again.')
    expect(wrapper.find('[data-testid="section-body-loading"]').exists()).toBe(false)
  })
})
