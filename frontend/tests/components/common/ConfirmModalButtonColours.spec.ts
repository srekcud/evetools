import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import ConfirmModal from '@/components/common/ConfirmModal.vue'

const CONFIRM_LABEL = 'Go'

enableAutoUnmount(afterEach)

async function mountWithColor(confirmColor?: 'red' | 'emerald' | 'cyan', extraProps: Record<string, unknown> = {}) {
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } })
  const wrapper = mount(ConfirmModal, {
    props: { show: true, title: 'Title', confirmLabel: CONFIRM_LABEL, ...(confirmColor ? { confirmColor } : {}), ...extraProps },
    global: { plugins: [i18n] },
    attachTo: document.body,
  })
  await flushPromises()
  return wrapper
}

function buttonLabelled(label: string): HTMLButtonElement {
  return Array.from(document.querySelectorAll('button')).find((button) => button.textContent?.trim() === label) as HTMLButtonElement
}

const LEGACY_FILLS = ['bg-red-600', 'bg-emerald-600', 'bg-cyan-600', 'hover:bg-red-500', 'hover:bg-emerald-500', 'hover:bg-cyan-500', 'text-white']

describe('ConfirmModal confirm button colours', () => {
  it.each([
    ['red', 'btn-danger'],
    ['emerald', 'btn-success'],
    ['cyan', 'btn-primary'],
  ] as const)('uses %s as %s', async (color, utility) => {
    await mountWithColor(color)

    const classes = buttonLabelled(CONFIRM_LABEL).classList
    expect(classes.contains(utility)).toBe(true)
    for (const legacy of LEGACY_FILLS) expect(classes.contains(legacy)).toBe(false)
  })

  it('defaults to the danger utility', async () => {
    await mountWithColor()

    expect(buttonLabelled(CONFIRM_LABEL).classList.contains('btn-danger')).toBe(true)
  })

  it('draws the cancel button as the original outlined slate button', async () => {
    await mountWithColor('red')

    const classes = buttonLabelled('Cancel').classList
    for (const original of ['rounded-lg', 'border', 'border-slate-700', 'text-slate-400', 'hover:text-white', 'hover:bg-slate-800']) {
      expect(classes.contains(original)).toBe(true)
    }
    expect(classes.contains('btn-secondary')).toBe(false)
  })

  it('greys the disabled confirm button as before', async () => {
    await mountWithColor('red', { confirmDisabled: true })

    const classes = buttonLabelled(CONFIRM_LABEL).classList
    expect(classes.contains('disabled:bg-slate-700')).toBe(true)
    expect(classes.contains('disabled:text-slate-500')).toBe(true)
  })

  it('still disables the confirm button while loading', async () => {
    await mountWithColor('red', { isLoading: true })

    expect(buttonLabelled(CONFIRM_LABEL).disabled).toBe(true)
  })
})
