<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import ConfirmModal from '@/components/common/ConfirmModal.vue'
import ErrorBanner from '@/components/common/ErrorBanner.vue'
import SkeletonRows from '@/components/common/SkeletonRows.vue'
import UnknownValue from '@/components/common/UnknownValue.vue'
import CharacterSyncFailuresAlert from '@/components/industry/CharacterSyncFailuresAlert.vue'
import DoctrineCharacterFittings from '@/components/industry/DoctrineCharacterFittings.vue'
import DoctrineCorporationPanel from '@/components/industry/DoctrineCorporationPanel.vue'
import DoctrineLossesPanel from '@/components/industry/DoctrineLossesPanel.vue'
import { VERDICT_BADGE_CLASSES, VERDICT_COUNT_CLASSES, VERDICTS } from '@/components/industry/doctrineVerdictClasses'
import {
  useDoctrinesStore,
  type FleetDoctrineFit,
  type FleetDoctrinePilot,
  type FleetDoctrineSummary,
  type FlyingVerdict,
} from '@/stores/industry/doctrines'
import { useStructuresStore } from '@/stores/industry/structures'
import type { CharacterSyncFailure } from '@/stores/industry/types'

interface OpenedCell {
  characterId: number
  fitId: string
}

interface MatrixCell {
  fit: FleetDoctrineFit
  pilot: FleetDoctrinePilot | undefined
}

interface MatrixRow {
  characterId: number
  characterName: string
  cells: MatrixCell[]
}

const MAXIMUM_NAME_LENGTH = 80
const MAXIMUM_EFT_LENGTH = 20_000
const EFT_SEPARATOR = '\n\n'

const { t } = useI18n()
const store = useDoctrinesStore()
const structuresStore = useStructuresStore()

const name = ref('')
const eft = ref('')
const creating = ref(false)
const formError = ref<string | null>(null)

const addedEft = ref('')
const adding = ref(false)
const addError = ref<string | null>(null)

const actionError = ref<string | null>(null)
const openedCell = ref<OpenedCell | null>(null)
const doctrineToDelete = ref<FleetDoctrineSummary | null>(null)
const fitToDelete = ref<FleetDoctrineFit | null>(null)
const deleting = ref(false)

const syncing = ref(false)
const syncError = ref<string | null>(null)
const syncFailures = ref<CharacterSyncFailure[]>([])

const fits = computed<FleetDoctrineFit[]>(() => store.selected?.fits ?? [])

const matrixRows = computed<MatrixRow[]>(() => {
  const namesByCharacter = new Map<number, string>()
  for (const fit of fits.value) {
    for (const pilot of fit.pilots) namesByCharacter.set(pilot.characterId, pilot.characterName)
  }
  return [...namesByCharacter]
    .map(([characterId, characterName]) => ({
      characterId,
      characterName,
      cells: fits.value.map(fit => ({ fit, pilot: fit.pilots.find(candidate => candidate.characterId === characterId) })),
    }))
    .sort((first, second) => first.characterName.localeCompare(second.characterName))
})

const needsSkillsSync = computed(() => fits.value.some(fit => fit.pilots.some(pilot => pilot.verdict === 'unknown' && pilot.gaps.some(gap => gap.heldLevel === null))))

const openedDetail = computed(() => {
  const cell = openedCell.value
  if (cell === null) return null
  const fit = fits.value.find(candidate => candidate.id === cell.fitId)
  const pilot = fit?.pilots.find(candidate => candidate.characterId === cell.characterId)
  return fit !== undefined && pilot !== undefined ? { fit, pilot } : null
})

function isOpened(fit: FleetDoctrineFit, characterId: number): boolean {
  return openedCell.value?.fitId === fit.id && openedCell.value.characterId === characterId
}

function toggleCell(fit: FleetDoctrineFit, characterId: number): void {
  openedCell.value = isOpened(fit, characterId) ? null : { characterId, fitId: fit.id }
}

function skillLabel(skill: { skillId: number, skillName: string | null }): string {
  return skill.skillName ?? `#${skill.skillId}`
}

function messageOf(cause: unknown, fallback: string): string {
  return cause instanceof Error ? cause.message : fallback
}

function countsLabel(fit: { countByVerdict: Record<FlyingVerdict, number> }): string {
  return t('industry.doctrines.counts', {
    canFly: fit.countByVerdict.can_fly,
    unknown: fit.countByVerdict.unknown,
    cannotFly: fit.countByVerdict.cannot_fly,
  })
}

async function toggleDoctrine(doctrineId: string): Promise<void> {
  if (store.selected?.id === doctrineId) {
    store.closeDoctrine()
    return
  }
  store.closeDoctrine()
  await store.fetchDoctrine(doctrineId)
}

async function submitDoctrine(): Promise<void> {
  if (creating.value) return
  creating.value = true
  formError.value = null
  try {
    await store.createDoctrine({ name: name.value.trim(), eft: eft.value })
    name.value = ''
    eft.value = ''
  } catch (cause) {
    formError.value = messageOf(cause, t('industry.doctrines.form.failed'))
  } finally {
    creating.value = false
  }
}

function withAppendedEft(current: string, appended: string): string {
  return current.trim() === '' ? appended : `${current.trimEnd()}${EFT_SEPARATOR}${appended}`
}

function useGameFits(gameEft: string): void {
  eft.value = withAppendedEft(eft.value, gameEft)
  if (store.selected !== null) addedEft.value = withAppendedEft(addedEft.value, gameEft)
}

async function submitAddedFits(): Promise<void> {
  const doctrine = store.selected
  if (doctrine === null || adding.value) return
  adding.value = true
  addError.value = null
  try {
    await store.addFits(doctrine.id, addedEft.value)
    addedEft.value = ''
  } catch (cause) {
    addError.value = messageOf(cause, t('industry.doctrines.addFits.failed'))
  } finally {
    adding.value = false
  }
}

async function confirmDeleteDoctrine(): Promise<void> {
  const target = doctrineToDelete.value
  if (target === null) return
  deleting.value = true
  actionError.value = null
  try {
    await store.deleteDoctrine(target.id)
  } catch (cause) {
    actionError.value = messageOf(cause, t('industry.doctrines.deleteFailed'))
  } finally {
    doctrineToDelete.value = null
    deleting.value = false
  }
}

async function confirmDeleteFit(): Promise<void> {
  const target = fitToDelete.value
  const doctrine = store.selected
  if (target === null || doctrine === null) return
  deleting.value = true
  actionError.value = null
  try {
    await store.deleteFit(doctrine.id, target.id)
  } catch (cause) {
    actionError.value = messageOf(cause, t('industry.doctrines.deleteFailed'))
  } finally {
    fitToDelete.value = null
    deleting.value = false
  }
}

async function synchroniseSkills(): Promise<void> {
  const doctrine = store.selected
  if (doctrine === null || syncing.value) return
  syncing.value = true
  syncError.value = null
  syncFailures.value = []
  try {
    syncFailures.value = await structuresStore.syncCharacterSkills()
    await store.fetchDoctrine(doctrine.id)
  } catch (cause) {
    syncError.value = messageOf(cause, t('industry.doctrines.sync.failed'))
  } finally {
    syncing.value = false
  }
}

watch(() => store.selected?.id, () => {
  openedCell.value = null
  addedEft.value = ''
  addError.value = null
  syncFailures.value = []
  syncError.value = null
})

onMounted(() => {
  void store.fetchDoctrines()
})
</script>

<template>
  <div class="space-y-6">
    <div>
      <h2 class="text-xl font-bold text-white">{{ t('industry.doctrines.title') }}</h2>
      <p class="text-sm text-slate-400">{{ t('industry.doctrines.subtitle') }}</p>
    </div>

    <form
      data-testid="doctrine-form"
      class="bg-slate-900 rounded-xl border border-slate-800 p-4 space-y-3"
      @submit.prevent="submitDoctrine"
    >
      <h3 class="text-xs font-semibold uppercase tracking-wider text-cyan-400">{{ t('industry.doctrines.form.title') }}</h3>
      <div>
        <label for="doctrine-name-input" class="block text-xs uppercase tracking-wider text-slate-500 mb-1">{{ t('industry.doctrines.form.nameLabel') }}</label>
        <input
          id="doctrine-name-input"
          v-model="name"
          data-testid="doctrine-name"
          type="text"
          :maxlength="MAXIMUM_NAME_LENGTH"
          :placeholder="t('industry.doctrines.form.namePlaceholder')"
          class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-lg text-sm text-slate-200 placeholder-slate-500 focus:outline-hidden focus:border-cyan-500"
        />
      </div>
      <div>
        <label for="doctrine-eft-input" class="block text-xs uppercase tracking-wider text-slate-500 mb-1">{{ t('industry.doctrines.form.eftLabel') }}</label>
        <textarea
          id="doctrine-eft-input"
          v-model="eft"
          data-testid="doctrine-eft"
          rows="6"
          :maxlength="MAXIMUM_EFT_LENGTH"
          spellcheck="false"
          :placeholder="t('industry.doctrines.form.eftPlaceholder')"
          class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-lg text-sm font-mono text-slate-200 placeholder-slate-500 focus:outline-hidden focus:border-cyan-500"
        ></textarea>
      </div>
      <ErrorBanner v-if="formError" data-testid="doctrine-form-error" :message="formError" dismissible @dismiss="formError = null" />
      <button
        type="submit"
        data-testid="doctrine-submit"
        class="px-4 py-2 btn-primary disabled:opacity-50 text-sm"
        :disabled="creating || name.trim() === '' || eft.trim() === ''"
      >{{ creating ? t('industry.doctrines.form.creating') : t('industry.doctrines.form.submit') }}</button>
    </form>

    <DoctrineCharacterFittings @use="useGameFits" />

    <ErrorBanner v-if="actionError" data-testid="doctrine-action-error" :message="actionError" dismissible @dismiss="actionError = null" />

    <div v-if="store.loading && store.doctrines.length === 0" class="bg-slate-900 rounded-xl border border-slate-800 overflow-hidden">
      <SkeletonRows :count="3" :columns="2" :label="t('common.actions.loading')" />
    </div>

    <ErrorBanner v-else-if="store.error" data-testid="doctrines-load-error" :message="store.error">
      <template #action>
        <button type="button" class="px-3 py-1.5 btn-secondary text-sm" @click="store.fetchDoctrines()">{{ t('common.actions.retry') }}</button>
      </template>
    </ErrorBanner>

    <p v-else-if="store.doctrines.length === 0" data-testid="doctrines-empty" class="p-6 text-sm text-slate-500 bg-slate-900 rounded-xl border border-slate-800">
      {{ t('industry.doctrines.empty') }}
    </p>

    <ul v-else class="space-y-3">
      <li
        v-for="doctrine in store.doctrines"
        :key="doctrine.id"
        data-testid="doctrine-row"
        class="bg-slate-900 rounded-xl border p-4"
        :class="store.selected?.id === doctrine.id ? 'border-cyan-500/50' : 'border-slate-800'"
      >
        <div class="flex items-center justify-between gap-3">
          <div class="min-w-0">
            <p data-testid="doctrine-name" class="truncate font-semibold text-slate-100" :title="doctrine.name">{{ doctrine.name }}</p>
            <p class="text-xs text-slate-500">{{ t('industry.doctrines.fitCount', doctrine.fits.length) }}</p>
          </div>
          <div class="flex items-center gap-2 shrink-0">
            <button
              type="button"
              data-testid="doctrine-open"
              class="px-3 py-1.5 btn-secondary text-sm"
              :aria-expanded="store.selected?.id === doctrine.id"
              @click="toggleDoctrine(doctrine.id)"
            >{{ store.selected?.id === doctrine.id ? t('industry.doctrines.close') : t('industry.doctrines.open') }}</button>
            <button
              type="button"
              data-testid="doctrine-delete"
              class="p-1.5 btn-ghost"
              :aria-label="t('industry.doctrines.deleteDoctrine', { name: doctrine.name })"
              :title="t('industry.doctrines.deleteDoctrine', { name: doctrine.name })"
              @click="doctrineToDelete = doctrine"
            >
              <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
              </svg>
            </button>
          </div>
        </div>
        <ul class="mt-3 flex flex-wrap gap-2">
          <li
            v-for="fit in doctrine.fits"
            :key="fit.id"
            class="inline-flex max-w-full items-center gap-2 px-2 py-1 rounded-sm border border-slate-700 bg-slate-800/60 text-xs"
            :title="`${fit.hullName} · ${fit.name}`"
          >
            <span class="truncate max-w-40 text-slate-300">{{ fit.name }}</span>
            <span class="shrink-0 inline-flex gap-1.5 font-mono" role="img" :aria-label="countsLabel(fit)" :title="countsLabel(fit)">
              <span v-for="verdict in VERDICTS" :key="verdict" :class="VERDICT_COUNT_CLASSES[verdict]">{{ fit.countByVerdict[verdict] }}</span>
            </span>
          </li>
        </ul>
      </li>
    </ul>

    <DoctrineLossesPanel v-if="store.doctrines.length > 0" />

    <div v-if="store.detailLoading && store.selected === null" class="bg-slate-900 rounded-xl border border-slate-800 overflow-hidden">
      <SkeletonRows :count="3" :columns="3" :label="t('common.actions.loading')" />
    </div>

    <ErrorBanner v-else-if="store.detailError" data-testid="doctrine-detail-error" :message="store.detailError" />

    <section
      v-if="store.selected"
      data-testid="doctrine-detail"
      class="bg-slate-900 rounded-xl border border-slate-800"
    >
      <div class="flex items-center justify-between gap-3 p-4 border-b border-slate-800">
        <h3 class="min-w-0 truncate text-base font-semibold text-white" :title="store.selected.name">{{ store.selected.name }}</h3>
        <button type="button" class="px-3 py-1.5 btn-ghost text-sm" @click="store.closeDoctrine()">{{ t('industry.doctrines.close') }}</button>
      </div>

      <div class="p-4 space-y-4">
        <div
          v-if="needsSkillsSync"
          data-testid="doctrine-sync-hint"
          role="status"
          class="p-3 bg-amber-500/20 border border-amber-500/50 rounded-lg text-sm text-amber-200 flex flex-wrap items-center justify-between gap-3"
        >
          <p class="min-w-0 flex-1">{{ t('industry.doctrines.sync.hint') }}</p>
          <button
            type="button"
            data-testid="doctrine-sync-skills"
            class="px-3 py-1.5 btn-primary disabled:opacity-50 text-sm"
            :disabled="syncing"
            @click="synchroniseSkills"
          >{{ syncing ? t('industry.doctrines.sync.syncing') : t('industry.doctrines.sync.button') }}</button>
        </div>

        <ErrorBanner v-if="syncError" data-testid="doctrine-sync-error" :message="syncError" dismissible @dismiss="syncError = null" />

        <CharacterSyncFailuresAlert
          v-if="syncFailures.length > 0"
          data-testid="doctrine-sync-failures"
          :title="t('industry.syncFailures.skillsTitle', syncFailures.length)"
          :failures="syncFailures"
          @dismiss="syncFailures = []"
        />

        <p v-if="matrixRows.length === 0" class="text-sm text-slate-500">{{ t('industry.doctrines.noPilots') }}</p>

        <div v-else class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="text-left text-xs uppercase tracking-wider text-slate-500">
                <th class="px-3 py-2 font-medium">{{ t('industry.doctrines.matrix.character') }}</th>
                <th v-for="fit in fits" :key="fit.id" data-testid="fit-header" class="px-3 py-2 font-medium align-bottom">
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
              <tr v-for="row in matrixRows" :key="row.characterId" class="border-t border-slate-800">
                <th scope="row" class="px-3 py-2 text-left font-normal text-slate-200">
                  <span class="block max-w-48 truncate" :title="row.characterName">{{ row.characterName }}</span>
                </th>
                <td v-for="cell in row.cells" :key="cell.fit.id" class="px-3 py-2">
                  <button
                    v-if="cell.pilot"
                    type="button"
                    data-testid="pilot-verdict"
                    :data-pilot="row.characterName"
                    :data-fit="cell.fit.name"
                    :data-verdict="cell.pilot.verdict"
                    :aria-pressed="isOpened(cell.fit, row.characterId)"
                    :title="`${row.characterName} · ${cell.fit.name}`"
                    class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-sm border text-xs font-medium uppercase tracking-wider transition-colors hover:brightness-125"
                    :class="[
                      VERDICT_BADGE_CLASSES[cell.pilot.verdict],
                      isOpened(cell.fit, row.characterId) ? 'ring-1 ring-cyan-400' : '',
                    ]"
                    @click="toggleCell(cell.fit, row.characterId)"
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

        <div
          v-if="openedDetail"
          data-testid="pilot-gaps"
          class="p-3 rounded-lg border border-slate-700 bg-slate-800/50 space-y-2"
        >
          <p class="text-sm font-semibold text-slate-100 truncate" :title="`${openedDetail.pilot.characterName} · ${openedDetail.fit.name}`">
            {{ t('industry.doctrines.gaps.title', { pilot: openedDetail.pilot.characterName, fit: openedDetail.fit.name }) }}
          </p>
          <ul v-if="openedDetail.pilot.gaps.length > 0" class="space-y-1">
            <li
              v-for="gap in openedDetail.pilot.gaps"
              :key="gap.skillId"
              data-testid="pilot-gap"
              :data-skill-id="gap.skillId"
              :data-required-level="gap.requiredLevel"
              :data-held-level="gap.heldLevel === null ? 'unknown' : gap.heldLevel"
              class="flex flex-wrap items-center justify-between gap-2 text-sm"
            >
              <span class="min-w-0 truncate text-slate-200" :title="skillLabel(gap)">{{ skillLabel(gap) }}</span>
              <span class="shrink-0 font-mono text-slate-300">
                {{ t('industry.doctrines.gaps.required', { level: gap.requiredLevel }) }}
                ·
                {{ t('industry.doctrines.gaps.held') }}
                <UnknownValue v-if="gap.heldLevel === null" />
                <template v-else>{{ gap.heldLevel }}</template>
              </span>
            </li>
          </ul>
          <p v-else-if="openedDetail.pilot.verdict === 'can_fly'" class="text-sm text-emerald-400">{{ t('industry.doctrines.gaps.none') }}</p>
          <p v-else class="text-sm text-amber-300">{{ t('industry.doctrines.gaps.unresolvedOnly') }}</p>
        </div>

        <DoctrineCorporationPanel :doctrine-id="store.selected.id" :fit-ids="fits.map(fit => fit.id)" />

        <div class="space-y-3">
          <h4 class="text-xs font-semibold uppercase tracking-wider text-cyan-400">{{ t('industry.doctrines.fits.title') }}</h4>
          <article
            v-for="fit in fits"
            :key="fit.id"
            data-testid="fit-card"
            class="p-3 rounded-lg border border-slate-800 bg-slate-950/40 space-y-2"
          >
            <div class="flex items-center justify-between gap-3">
              <p class="min-w-0 truncate text-sm text-slate-100" :title="`${fit.hullName} · ${fit.name}`">
                <span class="text-slate-500">{{ fit.hullName }}</span> · {{ fit.name }}
              </p>
              <button
                type="button"
                data-testid="fit-delete"
                class="shrink-0 p-1.5 btn-ghost disabled:opacity-30 disabled:cursor-not-allowed"
                :disabled="fits.length <= 1"
                :aria-label="t('industry.doctrines.fits.delete', { name: fit.name })"
                :title="fits.length <= 1 ? t('industry.doctrines.fits.lastFit') : t('industry.doctrines.fits.delete', { name: fit.name })"
                @click="fitToDelete = fit"
              >
                <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                </svg>
              </button>
            </div>
            <p v-if="fit.requirements.length === 0" class="text-xs text-slate-500">{{ t('industry.doctrines.fits.noRequirements') }}</p>
            <ul v-else class="flex flex-wrap gap-1.5" :aria-label="t('industry.doctrines.fits.requirements')">
              <li
                v-for="requirement in fit.requirements"
                :key="requirement.skillId"
                class="inline-flex max-w-full items-center gap-1.5 px-2 py-0.5 rounded-sm border border-slate-700 bg-slate-800/60 text-xs"
                :title="skillLabel(requirement)"
              >
                <span class="truncate max-w-40 text-slate-300">{{ skillLabel(requirement) }}</span>
                <span class="font-mono text-cyan-400">{{ requirement.level }}</span>
              </li>
            </ul>
            <div v-if="fit.unresolvedNames.length > 0">
              <p class="text-xs text-amber-300">{{ t('industry.doctrines.fits.unresolved') }}</p>
              <ul class="mt-1 space-y-0.5">
                <li
                  v-for="unresolved in fit.unresolvedNames"
                  :key="unresolved"
                  data-testid="fit-unresolved"
                  class="truncate font-mono text-xs text-slate-400"
                  :title="unresolved"
                >{{ unresolved }}</li>
              </ul>
            </div>
          </article>
        </div>

        <form class="space-y-2" data-testid="doctrine-add-fits-form" @submit.prevent="submitAddedFits">
          <label for="doctrine-add-eft-input" class="block text-xs uppercase tracking-wider text-slate-500">{{ t('industry.doctrines.addFits.label') }}</label>
          <textarea
            id="doctrine-add-eft-input"
            v-model="addedEft"
            data-testid="doctrine-add-eft"
            rows="4"
            :maxlength="MAXIMUM_EFT_LENGTH"
            spellcheck="false"
            :placeholder="t('industry.doctrines.form.eftPlaceholder')"
            class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-lg text-sm font-mono text-slate-200 placeholder-slate-500 focus:outline-hidden focus:border-cyan-500"
          ></textarea>
          <ErrorBanner v-if="addError" data-testid="doctrine-add-fits-error" :message="addError" dismissible @dismiss="addError = null" />
          <button
            type="submit"
            data-testid="doctrine-add-fits-submit"
            class="px-4 py-2 btn-secondary disabled:opacity-50 text-sm"
            :disabled="adding || addedEft.trim() === ''"
          >{{ adding ? t('industry.doctrines.form.creating') : t('industry.doctrines.addFits.submit') }}</button>
        </form>
      </div>
    </section>

    <ConfirmModal
      :show="doctrineToDelete !== null"
      :title="t('industry.doctrines.deleteTitle')"
      :message="t('industry.doctrines.deleteMessage', { name: doctrineToDelete?.name ?? '' })"
      :confirm-label="t('common.actions.delete')"
      :is-loading="deleting"
      confirm-test-id="doctrine-delete-confirm"
      @confirm="confirmDeleteDoctrine"
      @cancel="doctrineToDelete = null"
    />

    <ConfirmModal
      :show="fitToDelete !== null"
      :title="t('industry.doctrines.fits.deleteTitle')"
      :message="t('industry.doctrines.fits.deleteMessage', { name: fitToDelete?.name ?? '' })"
      :confirm-label="t('common.actions.delete')"
      :is-loading="deleting"
      confirm-test-id="fit-delete-confirm"
      @confirm="confirmDeleteFit"
      @cancel="fitToDelete = null"
    />
  </div>
</template>
