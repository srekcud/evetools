<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { isProfilerOn, setProfilerOn } from '@/services/profilerMode'

const { t } = useI18n()

const profilerOn = ref(isProfilerOn())

function toggle(): void {
  profilerOn.value = !profilerOn.value
  setProfilerOn(profilerOn.value)
}
</script>

<template>
  <div class="bg-slate-900 rounded-xl p-6 border border-slate-800">
    <div class="flex items-center justify-between gap-4">
      <h3 class="text-lg font-semibold text-slate-200">{{ t('admin.profiler.title') }}</h3>
      <button
        type="button"
        role="switch"
        data-testid="profiler-toggle"
        :aria-checked="profilerOn"
        :aria-label="t('admin.profiler.toggle')"
        class="relative w-11 h-6 rounded-full transition-colors"
        :class="profilerOn ? 'bg-cyan-500' : 'bg-slate-700'"
        @click="toggle"
      >
        <span
          aria-hidden="true"
          class="absolute top-0.5 left-0.5 w-5 h-5 rounded-full bg-slate-100 transition-transform"
          :class="profilerOn ? 'translate-x-5' : 'translate-x-0'"
        />
      </button>
    </div>
    <p class="mt-3 text-sm text-slate-400">{{ t('admin.profiler.description') }}</p>
  </div>
</template>
