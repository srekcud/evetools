import { enableAutoUnmount, flushPromises, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import type { GroupProjectStatus } from '@/stores/group-industry/types'
import { messageOf, TEST_LOCALES } from '../../localeTexts'
import {
  cockpitOf,
  mountCockpitDetail,
  nextAction,
  nyxProject,
  route,
} from './projectCockpitFixtures'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PROJECT_STATUSES: readonly GroupProjectStatus[] = ['draft', 'published', 'in_progress', 'selling', 'completed']
const DELETION_LOCK_WORDS: Record<string, string> = { en: 'no longer be deleted', fr: 'plus être supprimé' }

function mountOwnerProject(status: GroupProjectStatus): Promise<VueWrapper> {
  return mountCockpitDetail({
    project: nyxProject(status, 'owner'),
    bom: [],
    cockpit: cockpitOf(status, nextAction({ code: 'complete_project', targetStatus: 'completed' })),
  })
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  route.query = {}
  vi.mocked(apiRequest).mockReset()
})

describe('the owner can always delete their project', () => {
  it.each(PROJECT_STATUSES)('shows the delete button on a %s project', async status => {
    const wrapper = await mountOwnerProject(status)
    await flushPromises()

    expect(wrapper.find(`button[aria-label="${messageOf('en', 'groupIndustry.detail.delete')}"]`).exists()).toBe(true)
  })

  it('does not promise that closing the project locks its deletion', () => {
    for (const locale of TEST_LOCALES) {
      expect(messageOf(locale, 'groupIndustry.detail.completeConfirm.message'), locale).not.toContain(DELETION_LOCK_WORDS[locale])
    }
  })
})
