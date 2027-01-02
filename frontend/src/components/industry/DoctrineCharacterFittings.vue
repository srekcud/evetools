<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import ErrorBanner from '@/components/common/ErrorBanner.vue'
import SkeletonRows from '@/components/common/SkeletonRows.vue'
import { useDoctrinesStore, type CharacterFittings } from '@/stores/industry/doctrines'

const EFT_SEPARATOR = '\n\n'

const emit = defineEmits<{ use: [eft: string] }>()

const { t } = useI18n()
const store = useDoctrinesStore()

const checkedFittingIds = ref<number[]>([])

const hasFittings = computed(() => store.characterFittings.some(character => character.fittings.length > 0))

const checkedEfts = computed(() => store.characterFittings
  .flatMap(character => character.fittings)
  .filter(fitting => checkedFittingIds.value.includes(fitting.fittingId))
  .map(fitting => fitting.eft))

function statusMessage(character: CharacterFittings): string | null {
  if (character.status !== 'read') return t(`industry.doctrines.gameFits.status.${character.status}`)
  return character.fittings.length === 0 ? t('industry.doctrines.gameFits.noFits') : null
}

function useCheckedFittings(): void {
  if (checkedEfts.value.length === 0) return
  emit('use', checkedEfts.value.join(EFT_SEPARATOR))
  checkedFittingIds.value = []
}

onMounted(() => {
  void store.fetchCharacterFittings()
})
</script>

<template>
  <section data-testid="game-fits" class="bg-slate-900 rounded-xl border border-slate-800 p-4 space-y-4">
    <div>
      <h3 class="text-xs font-semibold uppercase tracking-wider text-cyan-400">{{ t('industry.doctrines.gameFits.title') }}</h3>
      <p class="text-sm text-slate-400">{{ t('industry.doctrines.gameFits.subtitle') }}</p>
    </div>

    <ErrorBanner v-if="store.characterFittingsError" data-testid="game-fits-error" :message="store.characterFittingsError">
      <template #action>
        <button type="button" class="px-3 py-1.5 btn-secondary text-sm" @click="store.fetchCharacterFittings()">{{ t('common.actions.retry') }}</button>
      </template>
    </ErrorBanner>

    <SkeletonRows v-else-if="store.characterFittingsLoading && store.characterFittings.length === 0" :count="2" :columns="2" :label="t('common.actions.loading')" />

    <ul v-else class="space-y-3">
      <li
        v-for="character in store.characterFittings"
        :key="character.characterId"
        data-testid="game-fits-character"
        :data-status="character.status"
        class="space-y-2"
      >
        <p class="max-w-64 truncate text-sm font-semibold text-slate-100" :title="character.characterName">{{ character.characterName }}</p>
        <p
          v-if="statusMessage(character) !== null"
          data-testid="game-fits-status"
          class="text-xs"
          :class="character.status === 'read' ? 'text-slate-500' : 'text-amber-300'"
        >{{ statusMessage(character) }}</p>
        <ul v-else class="space-y-1">
          <li v-for="fitting in character.fittings" :key="fitting.fittingId" data-testid="game-fit">
            <label class="flex items-center gap-3 text-sm text-slate-200 cursor-pointer">
              <input
                v-model="checkedFittingIds"
                type="checkbox"
                data-testid="game-fit-check"
                class="accent-cyan-400"
                :value="fitting.fittingId"
                :aria-label="t('industry.doctrines.gameFits.checkLabel', { name: fitting.name })"
              />
              <span class="min-w-0 max-w-64 truncate" :title="fitting.name">{{ fitting.name }}</span>
              <span class="min-w-0 max-w-40 truncate text-xs text-slate-400" :title="fitting.hullName">{{ fitting.hullName }}</span>
              <span class="font-mono text-xs text-slate-500">{{ t('industry.doctrines.gameFits.itemCount', fitting.itemCount) }}</span>
            </label>
          </li>
        </ul>
      </li>
    </ul>

    <button
      v-if="hasFittings"
      type="button"
      data-testid="game-fits-use"
      class="px-4 py-2 btn-secondary disabled:opacity-50 text-sm"
      :disabled="checkedEfts.length === 0"
      @click="useCheckedFittings"
    >{{ t('industry.doctrines.gameFits.use') }}</button>
  </section>
</template>
