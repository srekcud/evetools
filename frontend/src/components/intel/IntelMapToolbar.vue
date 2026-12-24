<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import IntelCheckbox from '@/components/intel/IntelCheckbox.vue'
import IntelSegmented from '@/components/intel/IntelSegmented.vue'
import IntelSystemPicker from '@/components/intel/IntelSystemPicker.vue'
import { BUTTON_DEFAULT_CLASS, LABEL_CLASS } from '@/components/intel/intelStyles'
import { INTEL_MAP_RANGES } from '@/stores/intelMap'
import type { IntelMapRange, OwnCharacter, SolarSystemChoice } from '@/types/intel'

defineProps<{
  characters: OwnCharacter[]
  selectedCharacterId: number | null
  originName: string | null
}>()

const emit = defineEmits<{
  selectCharacter: [eveCharacterId: number]
  chooseSystem: [system: SolarSystemChoice]
  detach: []
}>()

const range = defineModel<IntelMapRange>('range', { required: true })
const showBridges = defineModel<boolean>('showBridges', { required: true })
const showOwnCharacters = defineModel<boolean>('showOwnCharacters', { required: true })
const showKills = defineModel<boolean>('showKills', { required: true })
const showJumps = defineModel<boolean>('showJumps', { required: true })

const { t } = useI18n()

const rangeOptions = INTEL_MAP_RANGES.map(value => ({ value, label: String(value) }))

function onCharacterChange(event: Event): void {
  emit('selectCharacter', Number((event.target as HTMLSelectElement).value))
}
</script>

<template>
  <div class="mb-3.5 flex flex-wrap items-end gap-x-3.5 gap-y-2.5">
    <label class="block min-w-0">
      <span :class="[LABEL_CLASS, 'mb-1 block']">{{ t('intel.map.centeredOn') }}</span>
      <select
        class="h-8 max-w-56 truncate rounded border border-slate-600 bg-slate-900 px-2 text-[13px] text-slate-200"
        :value="selectedCharacterId ?? ''"
        @change="onCharacterChange"
      >
        <option v-if="selectedCharacterId === null" value="" disabled>{{ t('intel.map.noCharacterLocated') }}</option>
        <option v-for="character in characters" :key="character.eveCharacterId" :value="character.eveCharacterId" :disabled="character.solarSystemId === null">
          {{ character.name }} · {{ character.solarSystemName === null ? t('intel.unknown') : character.solarSystemName }}
        </option>
      </select>
    </label>
    <div class="w-48">
      <IntelSystemPicker :label="t('intel.map.manualSystem')" :selected-name="originName" @pick="emit('chooseSystem', $event)" />
    </div>
    <div>
      <span :class="[LABEL_CLASS, 'mb-1 block']">{{ t('intel.map.range') }}</span>
      <IntelSegmented v-model="range" :options="rangeOptions" :aria-label="t('intel.map.range')" />
    </div>
    <fieldset class="flex flex-wrap items-center gap-x-3.5 gap-y-1">
      <legend :class="[LABEL_CLASS, 'mb-1']">{{ t('intel.map.show') }}</legend>
      <IntelCheckbox v-model="showBridges" :label="t('intel.map.layers.bridges')" />
      <IntelCheckbox v-model="showOwnCharacters" :label="t('intel.map.layers.ownCharacters')" />
      <IntelCheckbox v-model="showKills" :label="t('intel.map.layers.kills')" />
      <IntelCheckbox v-model="showJumps" :label="t('intel.map.layers.jumps')" />
    </fieldset>
    <button type="button" :class="[BUTTON_DEFAULT_CLASS, 'ml-auto']" :title="t('intelCompanion.openTitle')" data-testid="intel-companion-open" @click="emit('detach')">{{ t('intelCompanion.detach') }}</button>
  </div>
</template>
