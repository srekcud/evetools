<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useGroupDistributionStore } from '@/stores/group-industry/distribution'
import { useAuthStore } from '@/stores/auth'
import { useFormatters } from '@/composables/useFormatters'
import { useEveImages } from '@/composables/useEveImages'
import { usePilotName } from '@/composables/usePilotName'
import type { GroupMember, GroupMemberRole } from '@/stores/group-industry/types'
import ConfirmModal from '@/components/common/ConfirmModal.vue'
import SkeletonRows from '@/components/common/SkeletonRows.vue'
import { useLastKnownCount } from '@/composables/useLastKnownCount'
import type { SkeletonColumn } from '@/utils/skeleton'

const props = defineProps<{
  projectId: string
  isAdmin: boolean
  isOwner: boolean
  ownerCorporationId?: number | null
}>()

const emit = defineEmits<{
  left: []
}>()

const { t } = useI18n()
const store = useGroupDistributionStore()
const authStore = useAuthStore()
const { formatDate } = useFormatters()
const { getCharacterPortraitUrl, onImageError } = useEveImages()
const { pilotName } = usePilotName()

const currentCharacterId = computed(() => authStore.user?.mainCharacter?.eveCharacterId ?? null)

// Accepted members only
const acceptedMembers = computed(() =>
  store.members.filter(m => m.status === 'accepted'),
)

const knownMemberCount = useLastKnownCount('group-members', () => acceptedMembers.value.length)

const skeletonHeaders = computed<SkeletonColumn[]>(() => [
  { label: t('groupIndustry.members.columns.character'), kind: 'lead' },
  { label: t('groupIndustry.members.columns.corporation'), width: '70%' },
  { label: t('groupIndustry.members.columns.role'), width: '48px' },
  { label: t('groupIndustry.members.columns.status'), width: '56px' },
  { label: t('groupIndustry.members.columns.joined'), width: '72px' },
  { label: t('groupIndustry.members.columns.actions'), width: '48px' },
])

// Confirm modal state
const confirmModal = ref({
  show: false,
  title: '',
  subtitle: '',
  confirmLabel: '',
  confirmColor: 'red' as 'red' | 'emerald' | 'cyan',
  icon: 'delete' as 'delete' | 'check',
  action: () => Promise.resolve(),
})

const ROLE_BADGE_CLASSES: Record<GroupMemberRole, string> = {
  owner: 'bg-amber-500/15 text-amber-400 border-amber-500/25',
  admin: 'bg-cyan-500/15 text-cyan-400 border-cyan-500/25',
  member: 'bg-slate-700 text-slate-400 border-slate-600',
}

function statusLabel(member: GroupMember): string {
  const active = t('groupIndustry.members.status.active')
  if (member.role === 'owner') {
    return `${active} · ${t('groupIndustry.members.entry.creator')}`
  }
  if (props.ownerCorporationId == null || member.corporationId == null) {
    return active
  }
  const entry = member.corporationId === props.ownerCorporationId ? 'sameCorporation' : 'shortLinkApproved'

  return `${active} · ${t(`groupIndustry.members.entry.${entry}`)}`
}

function isCurrentUser(member: GroupMember): boolean {
  return currentCharacterId.value != null && member.characterId === currentCharacterId.value
}

function canLeave(member: GroupMember): boolean {
  return isCurrentUser(member) && member.role !== 'owner'
}

function hasContributed(member: GroupMember): boolean {
  return member.contributionCount > 0
}

function canManage(member: GroupMember): boolean {
  if (member.role === 'owner') {
    return false
  }

  return props.isOwner || (props.isAdmin && member.role === 'member')
}

function confirmPromote(member: GroupMember): void {
  confirmModal.value = {
    show: true,
    title: t('groupIndustry.members.confirm.promoteTitle'),
    subtitle: t('groupIndustry.members.confirm.promoteSubtitle', { name: pilotName(member.characterName) }),
    confirmLabel: t('groupIndustry.members.confirm.promote'),
    confirmColor: 'cyan',
    icon: 'check',
    action: () => store.updateMember(props.projectId, member.id, { role: 'admin' }),
  }
}

function confirmDemote(member: GroupMember): void {
  confirmModal.value = {
    show: true,
    title: t('groupIndustry.members.confirm.demoteTitle'),
    subtitle: t('groupIndustry.members.confirm.demoteSubtitle', { name: pilotName(member.characterName) }),
    confirmLabel: t('groupIndustry.members.confirm.demote'),
    confirmColor: 'red',
    icon: 'delete',
    action: () => store.updateMember(props.projectId, member.id, { role: 'member' }),
  }
}

function confirmKick(member: GroupMember): void {
  confirmModal.value = {
    show: true,
    title: t('groupIndustry.members.confirm.kickTitle'),
    subtitle: t('groupIndustry.members.confirm.kickSubtitle', { name: pilotName(member.characterName) }),
    confirmLabel: t('groupIndustry.members.confirm.kick'),
    confirmColor: 'red',
    icon: 'delete',
    action: () => store.kickMember(props.projectId, member.id),
  }
}

function confirmLeave(): void {
  confirmModal.value = {
    show: true,
    title: t('groupIndustry.members.leaveProject'),
    subtitle: t('groupIndustry.members.leaveConfirm'),
    confirmLabel: t('groupIndustry.members.leaveProject'),
    confirmColor: 'red',
    icon: 'delete',
    action: async () => {
      const success = await store.leaveProject(props.projectId)
      if (success) {
        emit('left')
      }
    },
  }
}

async function handleConfirm(): Promise<void> {
  await confirmModal.value.action()
  confirmModal.value.show = false
}

onMounted(() => {
  store.fetchMembers(props.projectId)
})
</script>

<template>
  <!-- Loading -->
  <div v-if="store.loadingMembers" class="bg-slate-900/80 rounded-xl border border-slate-800 overflow-hidden mb-6">
    <SkeletonRows :headers="skeletonHeaders" :count="knownMemberCount" :label="t('common.status.loading')" />
  </div>

  <!-- Members Table -->
  <div v-else class="bg-slate-900/80 rounded-xl border border-slate-800 overflow-hidden mb-6">
    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead>
          <tr class="text-xs text-slate-500 uppercase tracking-wider border-b border-slate-800">
            <th class="text-left py-3 px-6">{{ t('groupIndustry.members.columns.character') }}</th>
            <th class="text-left py-3 px-3">{{ t('groupIndustry.members.columns.corporation') }}</th>
            <th class="text-left py-3 px-3">{{ t('groupIndustry.members.columns.role') }}</th>
            <th class="text-center py-3 px-3">{{ t('groupIndustry.members.columns.status') }}</th>
            <th class="text-left py-3 px-3">{{ t('groupIndustry.members.columns.joined') }}</th>
            <th class="text-center py-3 px-6">{{ t('groupIndustry.members.columns.actions') }}</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-800/30">
          <tr
            v-for="member in acceptedMembers"
            :key="member.id"
            class="hover:bg-slate-800/30"
          >
            <!-- Character -->
            <td class="py-3 px-6">
              <div class="flex items-center gap-2.5">
                <img
                  loading="lazy"
                  decoding="async"
                  width="32"
                  height="32"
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
              <span class="text-sm text-slate-400">{{ member.corporationName || '--' }}</span>
            </td>
            <!-- Role -->
            <td class="py-3 px-3">
              <span
                class="text-xs px-2 py-0.5 rounded border font-medium"
                :class="ROLE_BADGE_CLASSES[member.role]"
              >{{ t(`groupIndustry.members.roles.${member.role}`) }}</span>
            </td>
            <!-- Status -->
            <td class="py-3 px-3 text-center">
              <div class="flex items-center justify-center gap-1.5">
                <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                <span class="text-xs text-emerald-400">{{ statusLabel(member) }}</span>
              </div>
            </td>
            <!-- Joined -->
            <td class="py-3 px-3 text-sm text-slate-400">{{ formatDate(member.joinedAt) }}</td>
            <!-- Actions -->
            <td class="py-3 px-6 text-center">
              <div v-if="canManage(member) && !isCurrentUser(member)" class="flex items-center justify-center gap-1.5">
                <!-- Promote (only for members) -->
                <button
                  v-if="isOwner && member.role === 'member'"
                  class="px-2 py-1 rounded bg-cyan-600/20 text-cyan-400 text-xs font-medium hover:bg-cyan-600/30 border border-cyan-600/30"
                  @click="confirmPromote(member)"
                >{{ t('groupIndustry.members.confirm.promote') }}</button>
                <!-- Demote (only for admins) -->
                <button
                  v-if="member.role === 'admin'"
                  class="px-2 py-1 rounded bg-slate-600/20 text-slate-400 text-xs font-medium hover:bg-slate-600/30 border border-slate-600/30"
                  @click="confirmDemote(member)"
                >{{ t('groupIndustry.members.confirm.demote') }}</button>
                <!-- Kick -->
                <button
                  class="px-2.5 py-1 rounded bg-red-600/10 text-red-400/70 text-xs font-medium hover:bg-red-600/20 hover:text-red-400 transition-colors border border-red-600/20"
                  @click="confirmKick(member)"
                >{{ t('groupIndustry.members.confirm.kick') }}</button>
              </div>
              <!-- Leave button for the current user -->
              <div v-else-if="canLeave(member)" class="flex items-center justify-center">
                <button
                  class="px-2.5 py-1 rounded bg-red-600/10 text-red-400/70 text-xs font-medium hover:bg-red-600/20 hover:text-red-400 transition-colors border border-red-600/20 disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:bg-red-600/10 disabled:hover:text-red-400/70"
                  :disabled="hasContributed(member)"
                  :title="hasContributed(member) ? t('groupIndustry.members.leaveBlockedByContributions') : undefined"
                  @click="confirmLeave"
                >{{ t('groupIndustry.members.leaveProject') }}</button>
              </div>
              <span v-else class="text-xs text-slate-500">--</span>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Error -->
  <div v-if="store.membersError" class="mt-4 bg-red-500/10 border border-red-500/20 rounded-xl p-4">
    <p class="text-sm text-red-400">{{ store.membersError }}</p>
  </div>
  <div v-if="store.error" class="mt-4 bg-red-500/10 border border-red-500/20 rounded-xl p-4">
    <p class="text-sm text-red-400">{{ store.error }}</p>
  </div>

  <!-- Confirm modal -->
  <ConfirmModal
    :show="confirmModal.show"
    :title="confirmModal.title"
    :subtitle="confirmModal.subtitle"
    :confirm-label="confirmModal.confirmLabel"
    :confirm-color="confirmModal.confirmColor"
    :icon="confirmModal.icon"
    @confirm="handleConfirm"
    @cancel="confirmModal.show = false"
  />
</template>
