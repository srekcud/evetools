import { computed, nextTick, ref, watch, type Ref } from 'vue'
import { isWithinSoundThreshold, threatAlertKey } from '@/intel/threatAlert'
import type { NearestThreat } from '@/intel/threats'

export function useIntelThreatAlert(threat: Ref<NearestThreat | null>, thresholdJumps: Ref<number>) {
  const active = computed(() => isWithinSoundThreshold(threat.value, thresholdJumps.value))
  const alertedKey = computed(() => (threat.value !== null && active.value ? threatAlertKey(threat.value) : null))
  const pulsing = ref(false)

  watch(alertedKey, async (key, previousKey) => {
    if (key === null || key === previousKey) return
    pulsing.value = false
    await nextTick()
    pulsing.value = true
  })

  return { active, pulsing }
}
