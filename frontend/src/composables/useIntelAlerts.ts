import { storeToRefs } from 'pinia'
import { watch } from 'vue'
import { useIntelAlertSettings } from '@/composables/useIntelAlertSettings'
import { i18n } from '@/i18n'
import { shouldAlert, shouldRelayAlert } from '@/intel/alertRules'
import { playAlertSound } from '@/intel/alertSound'
import type { ChannelReport } from '@/intel/chatLogWatcher'
import { distancesFromOrigin } from '@/intel/jumpDistances'
import { sendRemoteAlert } from '@/intel/remoteAlert'
import { MAX_RANGE, useIntelMapStore } from '@/stores/intelMap'
import { useIntelReportsStore } from '@/stores/intelReports'

export function useIntelAlerts(): void {
  const { alertSettings, soundMutedForSession } = useIntelAlertSettings()
  const { reports } = storeToRefs(useIntelReportsStore())
  const intelStore = useIntelMapStore()
  const { ownCharacters } = storeToRefs(intelStore)
  const lastAlertAtBySystem = new Map<number, number>()
  const lastRelayAtBySystem = new Map<number, number>()
  let newestHandledAt = Date.now()

  function ownCharacterJumps(report: ChannelReport): (number | null)[] {
    const systemIds = new Set(ownCharacters.value.flatMap(character => (character.solarSystemId === null ? [] : [character.solarSystemId])))
    return [...systemIds].map(originId => {
      const map = intelStore.mapOf(originId, MAX_RANGE)
      if (map === null) return null
      return distancesFromOrigin(map, originId, alertSettings.value.countBridges).get(report.system.id) ?? null
    })
  }

  function showNotification(report: ChannelReport): void {
    if (typeof Notification === 'undefined' || Notification.permission !== 'granted') return
    new Notification(i18n.global.t('intel.alerts.notificationTitle', { system: report.system.name }), {
      body: i18n.global.t('intel.alerts.notificationBody', { channel: report.channel }),
      tag: `intel-${report.system.id}`,
    })
  }

  function relayOn(report: ChannelReport, jumps: (number | null)[]): void {
    if (!shouldRelayAlert(report, jumps, alertSettings.value, lastRelayAtBySystem, Date.now())) return
    lastRelayAtBySystem.set(report.system.id, Date.now())
    void sendRemoteAlert(report)
  }

  function alertOn(report: ChannelReport): void {
    const jumps = ownCharacterJumps(report)
    relayOn(report, jumps)
    const decision = shouldAlert(report, jumps, alertSettings.value, lastAlertAtBySystem, Date.now())
    if (!decision.sound && !decision.notification) return
    lastAlertAtBySystem.set(report.system.id, Date.now())
    if (decision.sound && !soundMutedForSession.value) void playAlertSound(alertSettings.value.soundVolume)
    if (decision.notification) showNotification(report)
  }

  async function prepareDistances(): Promise<void> {
    const systemIds = new Set(ownCharacters.value.flatMap(character => (character.solarSystemId === null ? [] : [character.solarSystemId])))
    await Promise.all([...systemIds].map(originId => intelStore.loadMap(originId, MAX_RANGE)))
  }

  watch(ownCharacters, () => void prepareDistances(), { immediate: true })

  watch(reports, current => {
    const fresh = current.filter(report => report.at > newestHandledAt).sort((left, right) => left.at - right.at)
    if (fresh.length === 0) return
    newestHandledAt = fresh[fresh.length - 1].at
    fresh.forEach(alertOn)
  })
}
