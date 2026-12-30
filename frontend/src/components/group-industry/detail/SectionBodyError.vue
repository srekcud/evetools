<script setup lang="ts">
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
</script>

<template>
  <p data-testid="section-body-error" role="alert" class="text-sm text-red-400">{{ t('groupIndustry.detail.sectionLoadError') }}</p>
</template>
