<script setup lang="ts">
import ConfirmModal from '@/components/common/ConfirmModal.vue'
import DataTable from '@/components/common/DataTable.vue'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useGroupDistributionStore } from '@/stores/group-industry/distribution'
import { useFormatters } from '@/composables/useFormatters'
import { useEveImages } from '@/composables/useEveImages'
import { useToast } from '@/composables/useToast'
import { usePilotName } from '@/composables/usePilotName'
import type { GroupMember } from '@/stores/group-industry/types'

const props = defineProps<{
  projectId: string
  isAdmin: boolean
}>()

const { t } = useI18n()
const store = useGroupDistributionStore()
const { showToast } = useToast()
const { formatDate } = useFormatters()
const { getCharacterPortraitUrl, onImageError } = useEveImages()
const { pilotName } = usePilotName()

const pendingMembers = computed(() =>
  store.members.filter(m => m.status === 'pending'),
)

function corporationLabel(member: GroupMember): string {
  if (member.corporationName) {
    return member.corporationName
  }

  return member.corporationId ? t('groupIndustry.members.corporationNumber', { id: member.corporationId }) : '--'
}

function toastOutcome(successMessage: string): void {
  if (store.error !== null) {
    showToast(store.error, 'error')
    return
  }
  showToast(successMessage, 'success')
}

async function handleAccept(member: GroupMember): Promise<void> {
  await store.updateMember(props.projectId, member.id, { status: 'accepted' })
  toastOutcome(t('groupIndustry.toasts.memberAccepted'))
}

const rejectedMember = ref<GroupMember | null>(null)

async function handleReject(): Promise<void> {
  const member = rejectedMember.value
  if (member === null) return
  rejectedMember.value = null
  await store.kickMember(props.projectId, member.id)
  toastOutcome(t('groupIndustry.toasts.requestRejected'))
}
</script>

<template>
  <div v-if="pendingMembers.length > 0 || isAdmin" class="mb-6">
    <div class="flex items-center gap-3 mb-4">
      <h3 class="text-sm font-semibold text-slate-200 uppercase tracking-wider">{{ t('groupIndustry.members.pendingRequests') }}</h3>
      <span
        v-if="pendingMembers.length > 0"
        class="text-xs px-2 py-0.5 rounded bg-amber-500/15 text-amber-400 border border-amber-500/20 font-medium"
      >{{ pendingMembers.length }}</span>
    </div>

    <!-- Empty state -->
    <div
      v-if="pendingMembers.length === 0"
      class="bg-slate-900/80 rounded-xl border border-slate-800 p-8 text-center"
    >
      <p class="text-sm text-slate-500">{{ t('groupIndustry.members.noPending') }}</p>
      <p class="text-xs text-slate-500 mt-1">{{ t('groupIndustry.members.noPendingHint') }}</p>
    </div>

    <!-- Pending table -->
    <div v-else class="bg-slate-900/80 rounded-xl border border-amber-500/20 overflow-hidden">
      <DataTable>
        <table class="w-full text-sm">
          <thead>
            <tr class="text-xs text-slate-500 uppercase tracking-wider border-b border-slate-800">
              <th class="text-left py-3 px-6">{{ t('groupIndustry.members.columns.character') }}</th>
              <th class="text-left py-3 px-3">{{ t('groupIndustry.members.columns.corporation') }}</th>
              <th class="text-left py-3 px-3">{{ t('groupIndustry.members.columns.requested') }}</th>
              <th class="text-left py-3 px-3">{{ t('groupIndustry.members.columns.via') }}</th>
              <th class="text-center py-3 px-6">{{ t('groupIndustry.members.columns.actions') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="member in pendingMembers"
              :key="member.id"
              class="hover:bg-slate-800/30 bg-amber-500/[0.02]"
            >
              <!-- Character -->
              <td class="py-3 px-6">
                <div class="flex items-center gap-2.5">
                  <img
                    :src="getCharacterPortraitUrl(member.characterId, 32)"
                    :alt="pilotName(member.characterName)"
                    class="w-8 h-8 rounded-full border border-slate-700"
                    @error="onImageError"
                  />
                  <span class="text-slate-200 font-medium">{{ pilotName(member.characterName) }}</span>
                </div>
              </td>
              <!-- Corporation -->
              <td class="py-3 px-3">
                <span class="text-sm text-slate-400">{{ corporationLabel(member) }}</span>
              </td>
              <!-- Requested date -->
              <td class="py-3 px-3 text-sm text-slate-400">{{ formatDate(member.joinedAt) }}</td>
              <!-- Via -->
              <td class="py-3 px-3">
                <span class="text-xs px-2 py-0.5 rounded bg-slate-800 text-slate-500 border border-slate-700">{{ t('groupIndustry.members.viaShortLink') }}</span>
              </td>
              <!-- Actions -->
              <td class="py-3 px-6 text-center">
                <div v-if="isAdmin" class="flex items-center justify-center gap-1.5">
                  <button
                    class="px-3 py-1.5 rounded bg-emerald-600/20 text-emerald-400 text-xs font-medium hover:bg-emerald-600/30 transition-colors border border-emerald-600/30"
                    @click="handleAccept(member)"
                  >{{ t('groupIndustry.members.acceptRequest') }}</button>
                  <button
                    class="px-3 py-1.5 rounded bg-red-600/20 text-red-400 text-xs font-medium hover:bg-red-600/30 transition-colors border border-red-600/30"
                    @click="rejectedMember = member"
                  >{{ t('groupIndustry.members.rejectRequest') }}</button>
                </div>
                <span v-else class="text-xs text-slate-500">--</span>
              </td>
            </tr>
          </tbody>
        </table>
      </DataTable>
    </div>
  </div>

  <ConfirmModal
    :show="rejectedMember !== null"
    :title="t('groupIndustry.members.confirm.rejectRequestTitle')"
    :subtitle="rejectedMember !== null ? t('groupIndustry.members.confirm.rejectRequestSubtitle', { name: pilotName(rejectedMember.characterName) }) : undefined"
    :confirm-label="t('groupIndustry.members.rejectRequest')"
    confirm-color="red"
    icon="delete"
    @confirm="handleReject"
    @cancel="rejectedMember = null"
  />
</template>
