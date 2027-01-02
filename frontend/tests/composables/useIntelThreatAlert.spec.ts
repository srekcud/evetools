import { nextTick, ref } from 'vue'
import { useIntelThreatAlert } from '@/composables/useIntelThreatAlert'
import type { NearestThreat } from '@/intel/threats'
import { K7_MDS, ZERO_P_F3K } from '../intel/chatLogFixtures'
import { MINUTE_MS, reportOf } from '../intel/intelFixtures'

function threatOf(system: typeof K7_MDS, ageMs: number, jumps: number | null): NearestThreat {
  return { report: reportOf(system, ageMs), jumps }
}

async function settle(): Promise<void> {
  await nextTick()
  await nextTick()
}

describe('useIntelThreatAlert', () => {
  it('does not pulse for a threat already shown when the companion opens', async () => {
    const alert = useIntelThreatAlert(ref(threatOf(K7_MDS, MINUTE_MS, 2)), ref(3))
    await settle()

    expect(alert.active.value).toBe(true)
    expect(alert.pulsing.value).toBe(false)
  })

  it('pulses when a threat within the threshold appears', async () => {
    const threat = ref<NearestThreat | null>(null)
    const alert = useIntelThreatAlert(threat, ref(3))

    threat.value = threatOf(K7_MDS, MINUTE_MS, 2)
    await settle()

    expect(alert.active.value).toBe(true)
    expect(alert.pulsing.value).toBe(true)
  })

  it('stays inactive and silent for a threat beyond the threshold', async () => {
    const threat = ref<NearestThreat | null>(null)
    const alert = useIntelThreatAlert(threat, ref(3))

    threat.value = threatOf(K7_MDS, MINUTE_MS, 4)
    await settle()

    expect(alert.active.value).toBe(false)
    expect(alert.pulsing.value).toBe(false)
  })

  it('pulses when the threat moves within the threshold', async () => {
    const threat = ref<NearestThreat | null>(threatOf(K7_MDS, MINUTE_MS, 6))
    const threshold = ref(3)
    const alert = useIntelThreatAlert(threat, threshold)
    await settle()

    threshold.value = 8
    await settle()

    expect(alert.active.value).toBe(true)
    expect(alert.pulsing.value).toBe(true)
  })

  it('pulses again for a newer report of another system', async () => {
    const threat = ref<NearestThreat | null>(null)
    const alert = useIntelThreatAlert(threat, ref(3))
    threat.value = threatOf(K7_MDS, 5 * MINUTE_MS, 2)
    await settle()
    alert.pulsing.value = false

    threat.value = threatOf(ZERO_P_F3K, MINUTE_MS, 1)
    await settle()

    expect(alert.pulsing.value).toBe(true)
  })

  it('does not pulse again when the same report changes distance but stays within the threshold', async () => {
    const threat = ref<NearestThreat | null>(null)
    const alert = useIntelThreatAlert(threat, ref(3))
    threat.value = threatOf(K7_MDS, MINUTE_MS, 2)
    await settle()
    alert.pulsing.value = false

    threat.value = threatOf(K7_MDS, MINUTE_MS, 1)
    await settle()

    expect(alert.pulsing.value).toBe(false)
  })

  it('becomes inactive when the threat goes away', async () => {
    const threat = ref<NearestThreat | null>(threatOf(K7_MDS, MINUTE_MS, 2))
    const alert = useIntelThreatAlert(threat, ref(3))

    threat.value = null
    await settle()

    expect(alert.active.value).toBe(false)
  })
})
