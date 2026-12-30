import { enableAutoUnmount } from '@vue/test-utils'
import FactoryPlayerLines from '@/components/industry-factory/FactoryPlayerLines.vue'
import { useRunningJobsStore } from '@/stores/industry/runningJobs'
import type { RunningJobsData } from '@/stores/industry/types'
import { RUNNING_JOBS_URL, SLOT_CHARACTERS } from '../../industryFactoryFixtures'
import { isUnknown, mountFactory } from './mountFactory'

enableAutoUnmount(afterEach)

const RUNNING_JOBS: RunningJobsData = {
  characters: SLOT_CHARACTERS,
  timeline: [],
}

describe('FactoryPlayerLines', () => {
  it('shows the lines of a known character and the unknown label, never a zero, for a character with unknown skills', async () => {
    const { wrapper } = await mountFactory(FactoryPlayerLines, {
      answers: { [`GET ${RUNNING_JOBS_URL}`]: RUNNING_JOBS },
      seed: () => {
        useRunningJobsStore().data = RUNNING_JOBS
      },
    })

    const rows = wrapper.findAll('[data-testid="factory-player-row"]')
    expect(rows).toHaveLength(2)
    const [aria, brann] = rows
    expect(aria.text()).toContain('Aria Solberg')
    expect(aria.text()).toContain('8')
    expect(aria.text()).toContain('5')
    expect(isUnknown(aria)).toBe(false)
    expect(brann.text()).toContain('Brann Holt')
    expect(isUnknown(brann)).toBe(true)
    expect(brann.text()).not.toMatch(/\b0\b/)
  })
})
