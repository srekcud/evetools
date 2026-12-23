import { ref, watch } from 'vue'
import { loadAlertSettings, saveAlertSettings } from '@/intel/alertSettings'

const alertSettings = ref(loadAlertSettings())
const soundMutedForSession = ref(false)

watch(alertSettings, settings => saveAlertSettings(settings), { deep: true })

export function useIntelAlertSettings() {
  return { alertSettings, soundMutedForSession }
}
