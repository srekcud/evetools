<script setup lang="ts">
import { useRoute } from 'vue-router'
import GroupIndustryDetail from './GroupIndustryDetail.vue'

const route = useRoute()
</script>

<template>
  <GroupIndustryDetail :key="route.params.id as string" />
</template>
