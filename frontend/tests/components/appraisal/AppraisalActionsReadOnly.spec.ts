import { mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import AppraisalActions from '@/components/appraisal/AppraisalActions.vue'

function mountActions(readOnly: boolean | undefined) {
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } })
  return mount(AppraisalActions, {
    global: { plugins: [i18n] },
    props: {
      mergedItems: [],
      hasStructureResults: false,
      shortStructureName: 'Structure',
      jitaItemCount: 0,
      structureItemCount: 0,
      isSharing: false,
      shareUrl: null,
      readOnly,
    },
  })
}

function labels(wrapper: ReturnType<typeof mountActions>): string[] {
  return wrapper.findAll('button').map(button => button.text())
}

describe('AppraisalActions read-only mode', () => {
  it('hides the share action and keeps the table copy', () => {
    const buttonLabels = labels(mountActions(true))

    expect(buttonLabels).not.toContain(en.common.actions.share)
    expect(buttonLabels).toContain(en.appraisal.copyTable)
  })

  it('shows the share action when the mode is not set', () => {
    const buttonLabels = labels(mountActions(undefined))

    expect(buttonLabels).toContain(en.common.actions.share)
    expect(buttonLabels).toContain(en.appraisal.copyTable)
  })
})
