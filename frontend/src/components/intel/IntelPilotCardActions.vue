<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { BUTTON_ACCENT_CLASS, BUTTON_DEFAULT_CLASS, BUTTON_SMALL_CLASS } from '@/components/intel/intelStyles'
import { useOpenWindow } from '@/composables/useOpenWindow'
import type { PilotCard } from '@/intel/pilotDanger'
import type { PilotRow } from '@/intel/pilotRows'

const props = defineProps<{
  row: PilotRow
  card: PilotCard | null
}>()

const { t } = useI18n()
const { openInfo } = useOpenWindow()

const zkillboardUrl = computed(() => (props.card === null ? null : props.card.zkillboard.url))

function openPilot(): void {
  if (props.row.characterId !== null) void openInfo(props.row.characterId)
}
</script>

<template>
  <a v-if="zkillboardUrl !== null" :href="zkillboardUrl" target="_blank" rel="noopener noreferrer" :class="[BUTTON_DEFAULT_CLASS, BUTTON_SMALL_CLASS]">{{ t('intel.pilots.card.zkillboard') }}</a>
  <button type="button" :class="[BUTTON_ACCENT_CLASS, BUTTON_SMALL_CLASS]" @click="openPilot">{{ t('intel.openInGame') }}</button>
</template>
