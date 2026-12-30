<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import SkeletonRows from '@/components/common/SkeletonRows.vue'

const { t } = useI18n()
</script>

<template>
  <SkeletonRows data-testid="section-body-loading" :count="3" :columns="3" :label="t('common.status.loading')" />
</template>
