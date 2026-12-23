<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import IndustryTodoPlaceGroup from '@/components/industry-todo/TodoPlaceGroup.vue'
import type { PlaceGroup } from '@/utils/todoPlaces'

defineProps<{
  group: PlaceGroup
  onTop: boolean
}>()

const { t } = useI18n()
</script>

<template>
  <section data-testid="station-todo" class="border border-slate-800 bg-slate-950" :class="onTop ? 'mb-4' : 'mt-4'">
    <h2 data-testid="station-todo-title" class="border-b border-slate-800 px-3 py-2 font-display text-sm font-semibold tracking-wide text-slate-100">{{ t('groupIndustry.station.todoHere') }}</h2>
    <IndustryTodoPlaceGroup :group="group" />
  </section>
</template>
