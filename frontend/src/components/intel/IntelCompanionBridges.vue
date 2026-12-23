<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { BUTTON_ACCENT_CLASS, BUTTON_SMALL_CLASS } from '@/components/intel/intelStyles'
import type { IntelBridge } from '@/types/intel'

defineProps<{
  bridges: IntelBridge[]
  error: string | null
  rangeJumps: number
}>()

const emit = defineEmits<{ route: [solarSystemId: number, solarSystemName: string] }>()

const { t } = useI18n()

function pathOf(bridge: IntelBridge): string {
  return `${bridge.source.solarSystemName} → ${bridge.destination.solarSystemName}`
}
</script>

<template>
  <section class="mt-2.5" :aria-label="t('intelCompanion.bridges.title', { count: rangeJumps })">
    <h3 class="mx-3 mb-1 flex items-center gap-1.5 font-display text-[11px] font-bold uppercase tracking-[0.14em] text-cyan-400">
      {{ t('intelCompanion.bridges.title', { count: rangeJumps }) }}
      <span class="font-mono font-normal tracking-normal text-slate-400">{{ bridges.length }}</span>
    </h3>
    <p v-if="error !== null" role="alert" class="mx-3 border-l-2 border-red-500 bg-red-500/10 px-2 py-1 text-xs text-red-300">{{ t('intel.bridges.failed', { cause: error }) }}</p>
    <p v-else-if="bridges.length === 0" class="px-3 py-1 text-xs text-slate-400" data-testid="intel-companion-no-bridges">{{ t('intelCompanion.bridges.empty', { count: rangeJumps }) }}</p>
    <ul v-else class="flex flex-col gap-0.5 px-3" data-testid="intel-companion-bridges">
      <li
        v-for="bridge in bridges"
        :key="bridge.structureId"
        class="grid grid-cols-[1fr_auto_auto] items-center gap-2 border-l-2 bg-violet-400/5 px-1.5 py-1"
        :class="bridge.stale ? 'border-slate-600 opacity-55' : 'border-violet-400'"
        :data-stale="bridge.stale"
      >
        <span class="min-w-0">
          <span class="block truncate text-[13px] font-semibold text-slate-100" :title="pathOf(bridge)">{{ pathOf(bridge) }}</span>
          <span v-if="bridge.stale" class="block text-xs text-slate-400">{{ t('intel.bridges.stale') }}</span>
        </span>
        <span class="font-mono text-xs text-violet-300">
          <template v-if="bridge.jumpsFromOrigin !== null">{{ t('intelCompanion.jumps', { count: bridge.jumpsFromOrigin }, bridge.jumpsFromOrigin) }}</template>
          <template v-else>{{ t('intel.unknown') }}</template>
        </span>
        <button
          type="button"
          :class="[BUTTON_ACCENT_CLASS, BUTTON_SMALL_CLASS]"
          :aria-label="t('intelCompanion.bridges.routeTo', { system: bridge.source.solarSystemName })"
          @click="emit('route', bridge.source.solarSystemId, bridge.source.solarSystemName)"
        >{{ t('intel.bridges.route') }}</button>
      </li>
    </ul>
  </section>
</template>
