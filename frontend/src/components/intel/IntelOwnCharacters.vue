<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import IntelCard from '@/components/intel/IntelCard.vue'
import { useEveImages } from '@/composables/useEveImages'
import type { OwnCharacter } from '@/types/intel'

type ThreatDisplay = { kind: 'unknown' } | { kind: 'calm' } | { kind: 'threat'; jumps: number }

const PORTRAIT_SIZE = 64
const CLOSE_THREAT_JUMPS = 2

const props = defineProps<{
  characters: OwnCharacter[]
  threatJumpsByCharacter: ReadonlyMap<number, number | null>
}>()

const { t } = useI18n()
const { getCharacterPortraitUrl, onImageError } = useEveImages()

function threatOf(character: OwnCharacter): ThreatDisplay {
  if (!props.threatJumpsByCharacter.has(character.eveCharacterId)) return { kind: 'unknown' }
  const jumps = props.threatJumpsByCharacter.get(character.eveCharacterId)
  return jumps === undefined || jumps === null ? { kind: 'calm' } : { kind: 'threat', jumps }
}

const rows = computed(() => props.characters.map(character => ({ character, threat: threatOf(character) })))
</script>

<template>
  <IntelCard :title="t('intel.characters.title')" :count="characters.length">
    <p v-if="characters.length === 0" class="px-3.5 py-4 text-[13px] text-slate-400">{{ t('intel.characters.empty') }}</p>
    <ul v-else>
      <li v-for="{ character, threat } in rows" :key="character.eveCharacterId" class="grid grid-cols-[30px_1fr_auto] items-center gap-2.5 border-b border-slate-800/50 px-3 py-1.5">
        <img loading="lazy" decoding="async" :src="getCharacterPortraitUrl(character.eveCharacterId, PORTRAIT_SIZE)" alt="" class="h-[30px] w-[30px] rounded" @error="onImageError" />
        <div class="min-w-0">
          <p class="truncate font-display text-sm font-semibold text-slate-100" :title="character.name">{{ character.name }}</p>
          <p class="truncate font-mono text-[11.5px] text-slate-400">
            {{ character.solarSystemName === null ? t('intel.unknown') : character.solarSystemName }}
            ·
            {{ character.online === null ? t('intel.unknown') : character.online ? t('intel.characters.online') : t('intel.characters.offline') }}
          </p>
        </div>
        <span v-if="threat.kind === 'unknown'" class="text-right font-mono text-[12.5px] text-slate-400">{{ t('intel.unknown') }}</span>
        <span v-else-if="threat.kind === 'calm'" class="text-right font-mono text-[12.5px] text-slate-400">{{ t('intel.characters.calm') }}</span>
        <span v-else class="text-right font-mono text-[12.5px]" :class="threat.jumps <= CLOSE_THREAT_JUMPS ? 'text-red-400' : 'text-amber-400'">{{ t('intel.characters.threatAt', { count: threat.jumps }) }}</span>
      </li>
    </ul>
  </IntelCard>
</template>
