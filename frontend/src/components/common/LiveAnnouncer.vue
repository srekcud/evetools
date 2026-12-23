<script setup lang="ts">
import { useAnnouncer } from '@/composables/useAnnouncer'

const { politeMessage, assertiveMessage, politeRevision, assertiveRevision } = useAnnouncer()
</script>

<template>
  <div>
    <div role="status" aria-live="polite" aria-atomic="true" class="sr-only">
      <span :key="politeRevision">{{ politeMessage }}</span>
    </div>
    <div role="alert" aria-live="assertive" aria-atomic="true" class="sr-only">
      <span :key="assertiveRevision">{{ assertiveMessage }}</span>
    </div>
  </div>
</template>
