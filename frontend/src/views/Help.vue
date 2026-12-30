<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { HELP_SECTIONS, loadLanguageCatalog, type HelpLanguage, type HelpPage, type LanguageCatalog } from '@/help/helpCatalog'
import { ARTICLE_CLASS } from '@/help/articleClass'
import { renderHelpMarkdown } from '@/help/renderHelpMarkdown'
import InfoPageShell from '@/components/layout/InfoPageShell.vue'
import { useAuthStore } from '@/stores/auth'

const { t, locale } = useI18n()
const route = useRoute()
const authStore = useAuthStore()

const signedIn = computed(() => authStore.isAuthenticated)

const languageCatalog = ref<LanguageCatalog | null>(null)
const loadFailed = ref(false)

async function loadActiveLanguage(language: HelpLanguage): Promise<void> {
  loadFailed.value = false
  try {
    const catalog = await loadLanguageCatalog(language)
    if (locale.value === language) {
      languageCatalog.value = catalog
    }
  } catch {
    if (locale.value === language) {
      loadFailed.value = true
    }
  }
}

watch(locale, language => loadActiveLanguage(language as HelpLanguage), { immediate: true })
const requestedPage = computed(() => (typeof route.query.page === 'string' ? route.query.page : null))

const currentPage = computed<HelpPage | null>(() => {
  if (requestedPage.value === null || languageCatalog.value === null) {
    return null
  }
  const catalog = languageCatalog.value
  const [section, slug, ...rest] = requestedPage.value.split('/')
  if (rest.length > 0) {
    return null
  }
  return HELP_SECTIONS
    .filter(name => name === section)
    .flatMap(name => catalog[name])
    .find(page => page.slug === slug) ?? null
})

const isPageNotFound = computed(() => languageCatalog.value !== null && requestedPage.value !== null && currentPage.value === null)
const renderedPage = computed(() => (currentPage.value === null ? '' : renderHelpMarkdown(currentPage.value.source, signedIn.value ? 1 : 0)))

function pageQuery(page: HelpPage): { page: string } {
  return { page: `${page.section}/${page.slug}` }
}

async function scrollToHash(): Promise<void> {
  if (route.hash === '' || currentPage.value === null) {
    return
  }
  await nextTick()
  document.getElementById(decodeURIComponent(route.hash.slice(1)))?.scrollIntoView({ behavior: 'smooth' })
}

watch([() => route.hash, currentPage], scrollToHash, { immediate: true, flush: 'post' })
</script>

<template>
  <InfoPageShell back-to="/" :back-label="t('help.backToApp')" :label="t('help.title')">
    <template v-if="currentPage">
      <nav :aria-label="t('help.breadcrumbLabel')" class="mb-8 flex flex-wrap items-center gap-2 text-sm text-slate-400">
        <RouterLink :to="{ name: 'help' }" class="text-cyan-400 hover:text-cyan-300 transition-colors">
          {{ t('help.title') }}
        </RouterLink>
        <span class="text-slate-600" aria-hidden="true">›</span>
        <span>{{ t(`help.sections.${currentPage.section}.title`) }}</span>
        <span class="text-slate-600" aria-hidden="true">›</span>
        <span class="text-slate-200" aria-current="page">{{ currentPage.title }}</span>
      </nav>
      <article :class="ARTICLE_CLASS" v-html="renderedPage" />
    </template>

    <p v-else-if="loadFailed" role="alert" class="text-sm text-red-400">{{ t('help.loadFailed') }}</p>

    <div v-else-if="languageCatalog === null" role="status" class="text-sm text-slate-400">{{ t('help.loading') }}</div>

    <div v-else-if="isPageNotFound" class="rounded-lg border border-slate-800 bg-slate-950/50 p-6">
      <p class="text-slate-300 mb-4">{{ t('help.pageNotFound') }}</p>
      <RouterLink :to="{ name: 'help' }" class="text-sm text-cyan-400 hover:text-cyan-300 transition-colors">
        {{ t('help.backToIndex') }}
      </RouterLink>
    </div>

    <template v-else>
      <h1 v-if="!signedIn" class="text-3xl font-bold text-slate-100 mb-10 pb-3 border-b border-cyan-500/30">{{ t('help.title') }}</h1>
      <h2 v-else class="text-3xl font-bold text-slate-100 mb-10 pb-3 border-b border-cyan-500/30">{{ t('help.title') }}</h2>
      <section v-for="section in HELP_SECTIONS" :key="section" class="mb-10">
        <h2 class="text-xl font-semibold text-slate-100 mb-4">{{ t(`help.sections.${section}.title`) }}</h2>
        <ul v-if="languageCatalog[section].length > 0" class="space-y-2">
          <li v-for="page in languageCatalog[section]" :key="page.slug">
            <RouterLink
              :to="{ name: 'help', query: pageQuery(page) }"
              class="text-cyan-400 hover:text-cyan-300 transition-colors"
            >
              {{ page.title }}
            </RouterLink>
          </li>
        </ul>
        <p v-else class="text-sm text-slate-400">{{ t('help.emptySection') }}</p>
      </section>
    </template>
  </InfoPageShell>
</template>
