<script setup lang="ts">
import { useI18n } from 'vue-i18n'

defineProps<{
  current: string
}>()

const { t } = useI18n()
</script>

<template>
  <nav
    :aria-label="t('industryModule.breadcrumb')"
    data-testid="industry-breadcrumb"
    class="mb-4 flex items-center gap-2 font-display text-xs uppercase tracking-wider text-slate-400"
  >
    <router-link :to="{ name: 'industry' }" class="hover:text-cyan-300">{{ t('industryModule.tabs.workshop') }}</router-link>
    <span aria-hidden="true">{{ ' › ' }}</span>
    <span aria-current="page" class="text-slate-200">{{ current }}</span>
  </nav>
</template>
