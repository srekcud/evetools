import { enableAutoUnmount, mount, type VueWrapper } from '@vue/test-utils'
import { defineComponent, h, ref } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { useCombobox } from '@/composables/useCombobox'

enableAutoUnmount(afterEach)

const RESULTS = ['Tritanium', 'Pyerite', 'Mexallon']
const LISTBOX_LABEL = 'Product results'

function mountCombobox(options: { items?: string[], isOpen?: boolean, showsNoResults?: boolean, locale?: 'en' | 'fr' } = {}) {
  const selected: string[] = []
  const parentKeydowns: string[] = []
  const items = ref<string[]>(options.items ?? RESULTS)
  const isOpen = ref(options.isOpen ?? true)
  const showsNoResults = ref(options.showsNoResults ?? false)

  const choose = (item: string) => {
    selected.push(item)
    isOpen.value = false
  }

  const Host = defineComponent({
    setup() {
      const combobox = useCombobox({ items, isOpen, label: LISTBOX_LABEL, showsNoResults, onSelect: choose })
      return () => h('div', [
        h('input', { ...combobox.inputAttributes.value, onKeydown: combobox.onKeydown, onBlur: combobox.onBlur }),
        isOpen.value
          ? h('div', { ...combobox.listboxAttributes.value }, items.value.map((item, index) => h('div', {
            key: item,
            ...combobox.optionAttributes(index),
            class: combobox.isActive(index) ? 'active' : '',
            onClick: () => choose(item),
          }, item)))
          : null,
        h('p', { role: 'status' }, combobox.statusMessage.value),
      ])
    },
  })

  const i18n = createI18n({ legacy: false, locale: options.locale ?? 'en', messages: { en, fr } })
  const wrapper = mount(Host, { global: { plugins: [i18n] } })
  wrapper.element.addEventListener('keydown', (event: Event) => parentKeydowns.push((event as KeyboardEvent).key))
  return { wrapper, selected, parentKeydowns, items, isOpen, showsNoResults }
}

async function press(wrapper: VueWrapper, key: string) {
  const event = new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true })
  wrapper.get('input').element.dispatchEvent(event)
  await wrapper.vm.$nextTick()
  return event
}

describe('useCombobox', () => {
  it('describes the field and the list with the combobox pattern', () => {
    const { wrapper } = mountCombobox()
    const input = wrapper.get('input')
    const listbox = wrapper.get('[role="listbox"]')

    expect(input.attributes('role')).toBe('combobox')
    expect(input.attributes('aria-autocomplete')).toBe('list')
    expect(input.attributes('aria-expanded')).toBe('true')
    expect(input.attributes('aria-controls')).toBe(listbox.attributes('id'))
    expect(input.attributes('aria-activedescendant')).toBeUndefined()
    expect(listbox.attributes('aria-label')).toBe(LISTBOX_LABEL)
    expect(wrapper.findAll('[role="option"]')).toHaveLength(RESULTS.length)
  })

  it('moves the active option with the arrow keys and wraps around', async () => {
    const { wrapper } = mountCombobox()
    const options = () => wrapper.findAll('[role="option"]')

    await press(wrapper, 'ArrowDown')
    expect(wrapper.get('input').attributes('aria-activedescendant')).toBe(options()[0]?.attributes('id'))
    expect(options()[0]?.attributes('aria-selected')).toBe('true')

    await press(wrapper, 'ArrowDown')
    await press(wrapper, 'ArrowDown')
    await press(wrapper, 'ArrowDown')
    expect(wrapper.get('input').attributes('aria-activedescendant')).toBe(options()[0]?.attributes('id'))

    await press(wrapper, 'ArrowUp')
    expect(wrapper.get('input').attributes('aria-activedescendant')).toBe(options()[2]?.attributes('id'))
    expect(options()[2]?.classes()).toContain('active')
  })

  it('chooses the active option on Enter', async () => {
    const { wrapper, selected } = mountCombobox()

    await press(wrapper, 'ArrowDown')
    await press(wrapper, 'ArrowDown')
    const enter = await press(wrapper, 'Enter')

    expect(selected).toEqual(['Pyerite'])
    expect(enter.defaultPrevented).toBe(true)
  })

  it('leaves Enter alone when no option is active', async () => {
    const { wrapper, selected } = mountCombobox()

    const enter = await press(wrapper, 'Enter')

    expect(selected).toEqual([])
    expect(enter.defaultPrevented).toBe(false)
  })

  it('closes the open list on Escape without letting the parent see the key', async () => {
    const { wrapper, parentKeydowns, isOpen } = mountCombobox()

    const escape = await press(wrapper, 'Escape')

    expect(isOpen.value).toBe(false)
    expect(wrapper.get('input').attributes('aria-expanded')).toBe('false')
    expect(escape.defaultPrevented).toBe(true)
    expect(parentKeydowns).not.toContain('Escape')
  })

  it('does not intercept Escape when the list is already closed', async () => {
    const { wrapper, parentKeydowns } = mountCombobox({ isOpen: false })

    const escape = await press(wrapper, 'Escape')

    expect(escape.defaultPrevented).toBe(false)
    expect(parentKeydowns).toContain('Escape')
  })

  it('opens a closed list with ArrowDown when there are results', async () => {
    const { wrapper, isOpen } = mountCombobox({ isOpen: false })

    await press(wrapper, 'ArrowDown')

    expect(isOpen.value).toBe(true)
  })

  it('closes the list as soon as the field loses focus', async () => {
    const { wrapper, isOpen } = mountCombobox()

    await wrapper.get('input').trigger('blur')

    expect(isOpen.value).toBe(false)
  })

  it('forgets the active option when the results change', async () => {
    const { wrapper, items } = mountCombobox()

    await press(wrapper, 'ArrowDown')
    items.value = ['Nocxium', 'Zydrine']
    await wrapper.vm.$nextTick()

    expect(wrapper.get('input').attributes('aria-activedescendant')).toBeUndefined()
  })

  it('announces the result count in the status region, in both languages', () => {
    expect(mountCombobox().wrapper.get('[role="status"]').text()).toBe('3 results')
    expect(mountCombobox({ locale: 'fr' }).wrapper.get('[role="status"]').text()).toBe('3 résultats')
  })

  it('announces an empty list instead of a count', () => {
    const { wrapper } = mountCombobox({ items: [], showsNoResults: true })

    expect(wrapper.get('[role="status"]').text()).toBe('No results')
  })
})
