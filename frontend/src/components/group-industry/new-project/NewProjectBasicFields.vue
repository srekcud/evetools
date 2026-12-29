<script setup lang="ts">
import { useId } from 'vue'
import { useI18n } from 'vue-i18n'

const projectName = defineModel<string>('projectName', { required: true })
const isPrivate = defineModel<boolean>('isPrivate', { required: true })
const isPersonalUse = defineModel<boolean>('isPersonalUse', { required: true })

const { t } = useI18n()
const projectNameFieldId = useId()
</script>

<template>
  <div>
    <label :for="projectNameFieldId" class="text-sm font-medium text-slate-300 mb-1.5 block">
      {{ t('groupIndustry.modals.newProject.nameLabel') }}
      <span class="text-slate-500 font-normal">({{ t('groupIndustry.modals.newProject.optional') }})</span>
    </label>
    <input
      :id="projectNameFieldId"
      v-model="projectName"
      type="text"
      :placeholder="t('groupIndustry.modals.newProject.namePlaceholder')"
      class="form-input w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm text-slate-200 placeholder-slate-500"
    />
  </div>

  <div>
    <label class="flex items-center gap-2.5 cursor-pointer">
      <input
        v-model="isPrivate"
        data-testid="project-private"
        type="checkbox"
        class="w-3.5 h-3.5 rounded border-slate-600 bg-slate-800 accent-cyan-500 cursor-pointer"
      />
      <span class="text-sm font-medium text-slate-300">{{ t('groupIndustry.modals.newProject.privateLabel') }}</span>
    </label>
    <p class="text-xs text-slate-500 mt-1.5">{{ t('groupIndustry.modals.newProject.privateHint') }}</p>
  </div>

  <div>
    <label class="flex items-center gap-2.5 cursor-pointer">
      <input
        v-model="isPersonalUse"
        data-testid="project-personal-use"
        type="checkbox"
        class="w-3.5 h-3.5 rounded border-slate-600 bg-slate-800 accent-cyan-500 cursor-pointer"
      />
      <span class="text-sm font-medium text-slate-300">{{ t('groupIndustry.modals.newProject.personalUseLabel') }}</span>
    </label>
    <p class="text-xs text-slate-500 mt-1.5">{{ t('groupIndustry.modals.newProject.personalUseHint') }}</p>
  </div>
</template>
