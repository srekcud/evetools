import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ProjectPrepareBlock from '@/components/group-industry/ProjectPrepareBlock.vue'
import ProjectStartupChoices from '@/components/group-industry/ProjectStartupChoices.vue'

vi.mock(import('@/stores/group-industry/planReads'), async importOriginal => ({
  ...(await importOriginal()),
  readPlanParts: vi.fn(async () => ({
    workStations: { workTypes: [] },
    sourcingDecisions: { rows: [] },
  })) as never,
}))

function mountBlock(status: string): VueWrapper {
  return mount(ProjectPrepareBlock, {
    props: { status },
    slots: {
      default: `<template #default="{ folded, foldable, expand, fold }">
        <ProjectStartupChoices project-id="project-nyx" :status="'${status}'" :can-edit="true" :folded="folded" :foldable="foldable" @expand="expand" @fold="fold" />
        <p v-if="!folded" data-testid="prepare-details">details</p>
      </template>`,
    },
    global: {
      plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })],
      components: { ProjectStartupChoices },
      stubs: { 'router-link': true },
    },
  })
}

enableAutoUnmount(afterEach)

beforeEach(() => setActivePinia(createPinia()))

describe('prepare block past the draft', () => {
  it('folds into one summary line with an Edit button', async () => {
    const wrapper = mountBlock('in_progress')
    await flushPromises()

    expect({
      folded: wrapper.find('[data-testid="startup-choices-folded"]').exists(),
      expanded: wrapper.find('[data-testid="startup-choices"]').exists(),
      details: wrapper.find('[data-testid="prepare-details"]').exists(),
      edit: wrapper.find('[data-testid="startup-choices-expand"]').text(),
    }).toEqual({ folded: true, expanded: false, details: false, edit: 'Edit' })
  })

  it('unfolds on Edit and folds back', async () => {
    const wrapper = mountBlock('in_progress')
    await flushPromises()

    await wrapper.find('[data-testid="startup-choices-expand"]').trigger('click')
    const unfolded = [wrapper.find('[data-testid="startup-choices"]').exists(), wrapper.find('[data-testid="prepare-details"]').exists()]
    await wrapper.find('[data-testid="startup-choices-fold"]').trigger('click')

    expect({ unfolded, refolded: wrapper.find('[data-testid="startup-choices-folded"]').exists() }).toEqual({ unfolded: [true, true], refolded: true })
  })

  it('stays open in a draft with no fold button', async () => {
    const wrapper = mountBlock('draft')
    await flushPromises()

    expect({
      block: wrapper.find('[data-testid="prepare-block"]').exists(),
      folded: wrapper.find('[data-testid="startup-choices-folded"]').exists(),
      foldButton: wrapper.find('[data-testid="startup-choices-fold"]').exists(),
      details: wrapper.find('[data-testid="prepare-details"]').exists(),
    }).toEqual({ block: true, folded: false, foldButton: false, details: true })
  })
})
