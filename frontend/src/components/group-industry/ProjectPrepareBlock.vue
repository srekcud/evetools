<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps<{
  status: string
}>()

const { t } = useI18n()

const isDraft = computed(() => props.status === 'draft')
const expanded = ref(false)
const folded = computed(() => !isDraft.value && !expanded.value)

function expand(): void {
  expanded.value = true
}

function fold(): void {
  expanded.value = false
}
</script>

<template>
  <section
    v-if="isDraft"
    data-testid="prepare-block"
    class="mb-6 rounded-xl border border-cyan-500/30 bg-slate-950/40 p-4"
  >
    <h2 class="font-display text-sm font-semibold uppercase tracking-widest text-cyan-400">
      {{ t('groupIndustry.prepare.title') }}
    </h2>
    <p class="mb-4 mt-1 text-xs text-slate-500">{{ t('groupIndustry.prepare.help') }}</p>
    <slot :folded="false" :foldable="false" :expand="expand" :fold="fold" />
  </section>
  <slot v-else :folded="folded" :foldable="true" :expand="expand" :fold="fold" />
</template>
