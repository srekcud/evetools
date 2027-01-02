<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import ErrorBanner from '@/components/common/ErrorBanner.vue'
import SkeletonRows from '@/components/common/SkeletonRows.vue'
import UnknownValue from '@/components/common/UnknownValue.vue'
import { VERDICT_BADGE_CLASSES, VERDICT_COUNT_CLASSES, VERDICTS } from '@/components/industry/doctrineVerdictClasses'
import {
  useDoctrineCorporationStore,
  type CorporationBoard,
  type CorporationBoardFit,
  type CorporationBoardPilot,
} from '@/stores/industry/doctrineCorporation'

interface OpenedCell {
  corporationId: number
  characterId: number
  fitId: string
}

interface MatrixRow {
  characterId: number
  characterName: string
  cells: { fit: CorporationBoardFit, pilot: CorporationBoardPilot | undefined }[]
}

const props = defineProps<{ doctrineId: string, fitIds: string[] }>()

const { t } = useI18n()
const store = useDoctrineCorporationStore()

const openedCell = ref<OpenedCell | null>(null)

const sharingEnabled = computed(() => store.board?.sharingEnabled ?? false)
const corporations = computed<CorporationBoard[]>(() => store.board?.corporations ?? [])

const openedDetail = computed(() => {
  const cell = openedCell.value
  if (cell === null) return null
  const fit = corporations.value.find(corporation => corporation.corporationId === cell.corporationId)?.fits.find(candidate => candidate.id === cell.fitId)
  const pilot = fit?.pilots.find(candidate => candidate.characterId === cell.characterId)
  return fit !== undefined && pilot !== undefined ? { fit, pilot } : null
})

function rowsOf(corporation: CorporationBoard): MatrixRow[] {
  const namesByCharacter = new Map<number, string>()
  for (const fit of corporation.fits) {
    for (const pilot of fit.pilots) namesByCharacter.set(pilot.characterId, pilot.characterName)
  }
  return [...namesByCharacter]
    .map(([characterId, characterName]) => ({
      characterId,
      characterName,
      cells: corporation.fits.map(fit => ({ fit, pilot: fit.pilots.find(candidate => candidate.characterId === characterId) })),
    }))
    .sort((first, second) => first.characterName.localeCompare(second.characterName))
}

function isOpened(corporation: CorporationBoard, fit: CorporationBoardFit, characterId: number): boolean {
  const cell = openedCell.value
  return cell?.corporationId === corporation.corporationId && cell.fitId === fit.id && cell.characterId === characterId
}

function toggleCell(corporation: CorporationBoard, fit: CorporationBoardFit, characterId: number): void {
  openedCell.value = isOpened(corporation, fit, characterId) ? null : { corporationId: corporation.corporationId, characterId, fitId: fit.id }
}

function skillLabel(skill: { skillId: number, skillName: string | null }): string {
  return skill.skillName ?? `#${skill.skillId}`
}

function countsLabel(fit: CorporationBoardFit): string {
  return t('industry.doctrines.counts', {
    canFly: fit.countByVerdict.can_fly,
    unknown: fit.countByVerdict.unknown,
    cannotFly: fit.countByVerdict.cannot_fly,
  })
}

async function changeSharing(enabled: boolean): Promise<void> {
  await store.shareSkills(props.doctrineId, enabled)
}

function load(): void {
  openedCell.value = null
  void store.fetchBoard(props.doctrineId)
}

watch(() => [props.doctrineId, props.fitIds.join(',')], load)
onMounted(load)
</script>

<template>
  <section data-testid="doctrine-corporation" class="space-y-3">
    <div>
      <h4 class="text-xs font-semibold uppercase tracking-wider text-cyan-400">{{ t('industry.doctrines.corporation.title') }}</h4>
      <p class="text-sm text-slate-400">{{ t('industry.doctrines.corporation.subtitle') }}</p>
    </div>

    <label class="flex cursor-pointer items-start gap-3 border border-slate-700 px-3 py-2 hover:border-slate-500">
      <input
        type="checkbox"
        class="mt-1 accent-cyan-400"
        data-testid="doctrine-corporation-share"
        :checked="sharingEnabled"
        :disabled="store.saving || store.board === null"
        @change="changeSharing(($event.target as HTMLInputElement).checked)"
      />
      <span class="min-w-0">
        <span class="block text-sm text-slate-100">{{ t('industry.doctrines.corporation.share') }}</span>
        <span class="block text-xs text-slate-400">{{ t('industry.doctrines.corporation.shareHint') }}</span>
      </span>
    </label>

    <ErrorBanner v-if="store.saveError" data-testid="doctrine-corporation-save-error" :message="store.saveError" />

    <SkeletonRows v-if="store.loading && store.board === null" :count="2" :columns="3" :label="t('common.actions.loading')" />

    <ErrorBanner v-else-if="store.error" data-testid="doctrine-corporation-error" :message="store.error">
      <template #action>
        <button type="button" class="px-3 py-1.5 btn-secondary text-sm" @click="load">{{ t('common.actions.retry') }}</button>
      </template>
    </ErrorBanner>

    <p
      v-else-if="store.board !== null && corporations.length === 0"
      data-testid="doctrine-corporation-no-corporation"
      class="text-sm text-slate-500"
    >{{ t('industry.doctrines.corporation.noCorporation') }}</p>

    <template v-else>
      <div
        v-for="corporation in corporations"
        :key="corporation.corporationId"
        data-testid="doctrine-corporation-board"
        :data-corporation-id="corporation.corporationId"
        class="space-y-2"
      >
        <p class="truncate text-sm font-semibold text-slate-100" :title="corporation.corporationName">{{ corporation.corporationName }}</p>

        <p
          v-if="rowsOf(corporation).length === 0"
          data-testid="doctrine-corporation-empty"
          class="text-sm text-slate-500"
        >{{ t('industry.doctrines.corporation.nobodyShares') }}</p>

        <div v-else class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="text-left text-xs uppercase tracking-wider text-slate-500">
                <th class="px-3 py-2 font-medium">{{ t('industry.doctrines.matrix.character') }}</th>
                <th v-for="fit in corporation.fits" :key="fit.id" class="px-3 py-2 font-medium align-bottom">
                  <div class="max-w-48" :title="`${fit.hullName} · ${fit.name}`">
                    <p class="truncate normal-case text-slate-500">{{ fit.hullName }}</p>
                    <p class="truncate normal-case text-sm text-slate-200">{{ fit.name }}</p>
                    <p class="font-mono normal-case inline-flex gap-1.5" role="img" :aria-label="countsLabel(fit)" :title="countsLabel(fit)">
                      <span v-for="verdict in VERDICTS" :key="verdict" :class="VERDICT_COUNT_CLASSES[verdict]">{{ fit.countByVerdict[verdict] }}</span>
                    </p>
                  </div>
                </th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in rowsOf(corporation)" :key="row.characterId" class="border-t border-slate-800">
                <th scope="row" class="px-3 py-2 text-left font-normal text-slate-200">
                  <span class="block max-w-48 truncate" :title="row.characterName">{{ row.characterName }}</span>
                </th>
                <td v-for="cell in row.cells" :key="cell.fit.id" class="px-3 py-2">
                  <button
                    v-if="cell.pilot"
                    type="button"
                    data-testid="corporation-verdict"
                    :data-pilot="row.characterName"
                    :data-fit="cell.fit.name"
                    :data-verdict="cell.pilot.verdict"
                    :aria-pressed="isOpened(corporation, cell.fit, row.characterId)"
                    :title="`${row.characterName} · ${cell.fit.name}`"
                    class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-sm border text-xs font-medium uppercase tracking-wider transition-colors hover:brightness-125"
                    :class="[
                      VERDICT_BADGE_CLASSES[cell.pilot.verdict],
                      isOpened(corporation, cell.fit, row.characterId) ? 'ring-1 ring-cyan-400' : '',
                    ]"
                    @click="toggleCell(corporation, cell.fit, row.characterId)"
                  >
                    <span aria-hidden="true" class="w-1.5 h-1.5 rounded-full bg-current"></span>
                    {{ t(`industry.doctrines.verdict.${cell.pilot.verdict}`) }}
                  </button>
                  <UnknownValue v-else />
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div
        v-if="openedDetail"
        data-testid="corporation-gaps"
        class="p-3 rounded-lg border border-slate-700 bg-slate-800/50 space-y-2"
      >
        <p class="text-sm font-semibold text-slate-100 truncate" :title="`${openedDetail.pilot.characterName} · ${openedDetail.fit.name}`">
          {{ t('industry.doctrines.gaps.title', { pilot: openedDetail.pilot.characterName, fit: openedDetail.fit.name }) }}
        </p>
        <ul v-if="openedDetail.pilot.missingSkills.length > 0" class="space-y-1">
          <li
            v-for="skill in openedDetail.pilot.missingSkills"
            :key="skill.skillId"
            data-testid="corporation-gap"
            :data-skill-id="skill.skillId"
            :data-required-level="skill.requiredLevel"
            class="flex flex-wrap items-center justify-between gap-2 text-sm"
          >
            <span class="min-w-0 truncate text-slate-200" :title="skillLabel(skill)">{{ skillLabel(skill) }}</span>
            <span class="shrink-0 font-mono text-slate-300">{{ t('industry.doctrines.gaps.required', { level: skill.requiredLevel }) }}</span>
          </li>
        </ul>
        <p v-else-if="openedDetail.pilot.verdict === 'can_fly'" class="text-sm text-emerald-400">{{ t('industry.doctrines.gaps.none') }}</p>
        <p v-else class="text-sm text-amber-300">{{ t('industry.doctrines.corporation.unknownHint') }}</p>
      </div>
    </template>
  </section>
</template>
