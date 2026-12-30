import { mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import ProfilerToggleCard from '@/components/admin/ProfilerToggleCard.vue'
import { PROFILER_STORAGE_KEY, isProfilerOn, setProfilerOn } from '@/services/profilerMode'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { messageOf } from '../../localeTexts'

function mountCard() {
  return mount(ProfilerToggleCard, {
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })] },
  })
}

beforeEach(() => {
  localStorage.clear()
})

describe('ProfilerToggleCard', () => {
  it('starts off and labels the switch', () => {
    const wrapper = mountCard()
    const toggle = wrapper.get('[data-testid="profiler-toggle"]')

    expect(toggle.attributes('aria-checked')).toBe('false')
    expect(toggle.attributes('aria-label')).toBe(messageOf('en', 'admin.profiler.toggle'))
  })

  it('switches the profiler on and remembers it', async () => {
    const wrapper = mountCard()

    await wrapper.get('[data-testid="profiler-toggle"]').trigger('click')

    expect(wrapper.get('[data-testid="profiler-toggle"]').attributes('aria-checked')).toBe('true')
    expect(isProfilerOn()).toBe(true)
  })

  it('switches the profiler off again', async () => {
    const wrapper = mountCard()
    const toggle = wrapper.get('[data-testid="profiler-toggle"]')

    await toggle.trigger('click')
    await toggle.trigger('click')

    expect(toggle.attributes('aria-checked')).toBe('false')
    expect(localStorage.getItem(PROFILER_STORAGE_KEY)).toBeNull()
  })

  it('starts on when the profiler was left on', () => {
    setProfilerOn(true)

    expect(mountCard().get('[data-testid="profiler-toggle"]').attributes('aria-checked')).toBe('true')
  })
})
