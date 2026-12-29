import { mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { defineComponent, h, type Plugin } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import { present } from '../present'

export function mountComposable<T>(setup: () => T, extraPlugins: Plugin[] = []) {
  let result = null as T | null
  const wrapper = mount(defineComponent({
    setup() {
      result = setup()
      return () => h('div')
    },
  }), {
    global: { plugins: [createPinia(), createI18n({ legacy: false, locale: 'en', messages: { en } }), ...extraPlugins] },
  })
  return { result: present(result, 'composable result'), wrapper }
}
