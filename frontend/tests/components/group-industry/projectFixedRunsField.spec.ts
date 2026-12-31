import { mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import ProjectFixedRunsField from '@/components/group-industry/ProjectFixedRunsField.vue'

const CHECKBOX = '[data-testid="project-fixed-runs"]'

function mountField(disabled = false) {
  return mount(ProjectFixedRunsField, {
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })] },
    props: { modelValue: false, disabled },
  })
}

describe('ProjectFixedRunsField', () => {
  it('emits the ticked value', async () => {
    const wrapper = mountField()

    await wrapper.get(CHECKBOX).setValue(true)

    expect(wrapper.emitted('update:modelValue')).toEqual([[true]])
  })

  it('cannot be ticked while disabled', () => {
    expect(mountField(true).get(CHECKBOX).attributes('disabled')).toBeDefined()
  })
})
