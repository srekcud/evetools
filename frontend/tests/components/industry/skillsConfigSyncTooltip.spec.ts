import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import { createMemoryHistory, createRouter } from 'vue-router'
import en from '@/i18n/locales/en.json'
import SkillsConfig from '@/components/industry/SkillsConfig.vue'
import { useStructuresStore } from '@/stores/industry/structures'

const SYNC_INFO = 'Updates the local cache from ESI. Data reflects your last in-game interaction.'
const PANEL = '[role="tooltip"]'
const EmptyView = { render: () => null }

function mountSkills() {
  setActivePinia(createPinia())
  vi.spyOn(useStructuresStore(), 'fetchCharacterSkills').mockResolvedValue(undefined)
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: EmptyView }, { path: '/characters', component: EmptyView }] })
  return mount(SkillsConfig, {
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } }), router] },
    attachTo: document.body,
  })
}

function infoTrigger(wrapper: ReturnType<typeof mountSkills>) {
  const trigger = wrapper.find('p button[type="button"]')
  if (!trigger.exists()) throw new Error('No sync info trigger')
  return trigger
}

enableAutoUnmount(afterEach)

describe('SkillsConfig sync information', () => {
  it('keeps the information out of the page until asked', () => {
    const wrapper = mountSkills()

    expect(wrapper.text()).not.toContain(SYNC_INFO)
  })

  it('shows the information when the icon takes the focus', async () => {
    const wrapper = mountSkills()
    const trigger = infoTrigger(wrapper)

    await trigger.trigger('focus')

    const panel = wrapper.find(PANEL)
    expect(panel.text()).toBe(SYNC_INFO)
    expect(trigger.attributes('aria-describedby')).toBe(panel.attributes('id'))
  })

  it('shows the information on hover and hides it on Escape', async () => {
    const wrapper = mountSkills()
    const trigger = infoTrigger(wrapper)

    await trigger.trigger('mouseenter')
    expect(wrapper.find(PANEL).exists()).toBe(true)

    await trigger.trigger('keydown', { key: 'Escape' })
    expect(wrapper.find(PANEL).exists()).toBe(false)
  })
})
