import { watch } from 'vue'
import { createRouter, createWebHistory, START_LOCATION, type LocationQuery, type RouteLocationRaw } from 'vue-router'
import { rememberModulePage } from '@/composables/useModuleLastPage'
import { registerNavigationPending } from '@/composables/useNavigationPending'
import { i18n } from '@/i18n'
import { useAuthStore } from '@/stores/auth'
import { announcePageAndFocusMain, applyDocumentTitle } from '@/router/pageNavigation'
import { DEFAULT_SETTINGS_SECTION, SETTINGS_PATH, SETTINGS_SECTIONS } from '@/constants/settingsSections'

const MINING_OPERATIONS_PATH = '/mining/operations'
const MINING_MOONS_PATH = '/mining/moons'
const MINING_STRUCTURES_PATH = '/mining/structures'
const MINING_SITES_PATH = '/mining/sites'
const MINING_ORE_VALUE_PATH = '/mining/ore-value'
const MINING_MY_MINING_PATH = '/mining/my-mining'
const INDUSTRY_PATH = '/industry'
const INDUSTRY_PROJECTS_PATH = '/industry/projects'
const INDUSTRY_ANALYSIS_PATH = '/industry/analysis'
const INDUSTRY_PRODUCTION_PATH = '/industry/production'
const INDUSTRY_REVENUE_PATH = '/industry/revenue'
const INDUSTRY_FACTORY_PATH = '/industry/factory'
const INDUSTRY_ANALYSIS_TABS: readonly string[] = ['margins', 'batch', 'buy-vs-build', 'pivot']
const INDUSTRY_PRODUCTION_TABS: readonly string[] = ['slots', 'stockpile', 'blueprints']
const INDUSTRY_WORKSHOP_TABS: readonly string[] = ['workshop', 'dashboard']
const PVE_REVENUE_PATH = '/pve/revenue'
const PVE_ESCALATIONS_PATH = '/pve/escalations'
const INTEL_MAP_PATH = '/intel'
const INTEL_PILOTS_PATH = '/intel/pilots'
const INTEL_BRIDGES_PATH = '/intel/bridges'
const INTEL_SOURCES_PATH = '/intel/sources'
const BALANCE_PATH = '/balance'
interface QueriedLocation {
  query: LocationQuery
}

const UUID_PATTERN = '[0-9a-fA-F-]{36}'

function queryWithout(query: LocationQuery, key: string): LocationQuery {
  const { [key]: _removed, ...rest } = query
  return rest
}

function formerIndustryTabLocation(to: QueriedLocation): RouteLocationRaw | true {
  const tab = to.query.tab
  if (typeof tab !== 'string') {
    return true
  }
  if (INDUSTRY_ANALYSIS_TABS.includes(tab)) {
    return { path: INDUSTRY_ANALYSIS_PATH, query: to.query }
  }
  if (INDUSTRY_PRODUCTION_TABS.includes(tab)) {
    return { path: INDUSTRY_PRODUCTION_PATH, query: to.query }
  }
  if (INDUSTRY_WORKSHOP_TABS.includes(tab)) {
    return { path: INDUSTRY_PATH, query: queryWithout(to.query, 'tab') }
  }
  return true
}

function formerMiningOperationsLocation(to: QueriedLocation): RouteLocationRaw {
  if (to.query.tab === 'season') {
    return { path: MINING_MY_MINING_PATH, query: to.query }
  }
  if (to.query.tab === 'sites') {
    return { path: MINING_SITES_PATH, query: queryWithout(to.query, 'tab') }
  }
  if (to.query.chunk !== undefined) {
    return { path: MINING_MOONS_PATH, query: to.query }
  }
  return { path: MINING_OPERATIONS_PATH, query: to.query }
}

function formerLedgerMiningLocation(to: QueriedLocation): RouteLocationRaw {
  switch (to.query.view) {
    case 'oreValue':
      return { path: MINING_ORE_VALUE_PATH, query: {} }
    case 'moonChunks':
      return { path: MINING_MOONS_PATH, query: {} }
    case 'moonTax':
      return { path: MINING_MOONS_PATH, query: { tab: 'tax' } }
    default:
      return { path: MINING_MY_MINING_PATH, query: {} }
  }
}

function formerLedgerLocation(to: QueriedLocation): RouteLocationRaw {
  switch (to.query.tab) {
    case 'mining':
      return formerLedgerMiningLocation(to)
    case 'pve':
      return { path: PVE_REVENUE_PATH, query: queryWithout(to.query, 'tab') }
    case 'escalations':
      return { path: PVE_ESCALATIONS_PATH, query: queryWithout(to.query, 'tab') }
    case 'industry':
      return { path: INDUSTRY_REVENUE_PATH, query: queryWithout(to.query, 'tab') }
    case 'settings':
      return { path: BALANCE_PATH, query: to.query }
    default:
      return { path: BALANCE_PATH, query: queryWithout(to.query, 'tab') }
  }
}

function formerBalanceIndustryLocation(to: QueriedLocation): RouteLocationRaw | true {
  if (to.query.tab !== 'industry') {
    return true
  }
  return { path: INDUSTRY_REVENUE_PATH, query: queryWithout(to.query, 'tab') }
}

function formerAssetsContractsLocation(to: QueriedLocation): RouteLocationRaw | true {
  if (to.query.tab !== 'contracts') {
    return true
  }
  return { path: '/contracts', query: queryWithout(to.query, 'tab') }
}

function settingsAccountLocation(to: QueriedLocation): RouteLocationRaw {
  return { name: 'settings', params: { section: DEFAULT_SETTINGS_SECTION }, query: to.query }
}

function settingsSectionRequired(to: QueriedLocation & { params: { section?: unknown } }): RouteLocationRaw | true {
  return to.params.section === undefined || to.params.section === '' ? settingsAccountLocation(to) : true
}

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  scrollBehavior(to) {
    if (to.hash) {
      return { el: to.hash, behavior: 'smooth' }
    }
    return { top: 0 }
  },
  routes: [
    {
      path: '/',
      name: 'home',
      redirect: '/dashboard',
    },
    {
      path: '/login',
      name: 'login',
      component: () => import('@/views/Login.vue'),
      meta: { requiresAuth: false, titleKey: 'pageTitles.login' },
    },
    {
      path: '/auth/eve/callback',
      name: 'eve-callback',
      component: () => import('@/views/Login.vue'),
      meta: { requiresAuth: false, titleKey: 'pageTitles.login' },
    },
    {
      path: '/dashboard',
      name: 'dashboard',
      component: () => import('@/views/Dashboard.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/characters',
      name: 'characters',
      component: () => import('@/views/Characters.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/assets',
      name: 'assets',
      component: () => import('@/views/Assets.vue'),
      beforeEnter: formerAssetsContractsLocation,
      meta: { requiresAuth: true },
    },
    {
      path: '/pve',
      redirect: to => ({ path: PVE_REVENUE_PATH, query: to.query }),
    },
    {
      path: PVE_REVENUE_PATH,
      name: 'pve-revenue',
      component: () => import('@/views/Pve/PveRevenue.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: PVE_ESCALATIONS_PATH,
      name: 'pve-escalations',
      component: () => import('@/views/Pve/PveEscalations.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: INTEL_MAP_PATH,
      name: 'intel-map',
      component: () => import('@/views/Intel/IntelMap.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: INTEL_PILOTS_PATH,
      name: 'intel-pilots',
      component: () => import('@/views/Intel/IntelPilots.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: INTEL_BRIDGES_PATH,
      name: 'intel-bridges',
      component: () => import('@/views/Intel/IntelBridges.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: INTEL_SOURCES_PATH,
      name: 'intel-sources',
      component: () => import('@/views/Intel/IntelSources.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: BALANCE_PATH,
      name: 'balance',
      component: () => import('@/views/Balance.vue'),
      beforeEnter: formerBalanceIndustryLocation,
      meta: { requiresAuth: true },
    },
    {
      path: '/ledger',
      redirect: formerLedgerLocation,
    },
    {
      path: '/industry',
      name: 'industry',
      component: () => import('@/views/Industry.vue'),
      props: { page: 'workshop' },
      beforeEnter: formerIndustryTabLocation,
      meta: { requiresAuth: true },
    },
    {
      path: '/industry/todo',
      name: 'industry-todo',
      component: () => import('@/views/IndustryTodo.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/industry/projects',
      name: 'industry-projects',
      component: () => import('@/views/GroupIndustry/GroupIndustryList.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/industry/analysis',
      name: 'industry-analysis',
      component: () => import('@/views/Industry.vue'),
      props: { page: 'analysis' },
      meta: { requiresAuth: true },
    },
    {
      path: '/industry/production',
      name: 'industry-production',
      component: () => import('@/views/Industry.vue'),
      props: { page: 'production' },
      meta: { requiresAuth: true },
    },
    {
      path: INDUSTRY_FACTORY_PATH,
      name: 'industry-factory',
      component: () => import('@/views/IndustryFactory.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: INDUSTRY_REVENUE_PATH,
      name: 'industry-revenue',
      component: () => import('@/views/IndustryRevenue.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/industry/skills',
      name: 'industry-skills',
      component: () => import('@/views/IndustrySkills.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/industry/hangars',
      name: 'industry-hangars',
      component: () => import('@/views/IndustryHangars.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/escalations',
      redirect: to => ({ path: PVE_ESCALATIONS_PATH, query: to.query }),
    },
    {
      path: '/planetary',
      name: 'planetary',
      component: () => import('@/views/PlanetaryInteraction.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/contracts',
      name: 'contracts',
      component: () => import('@/views/Contracts.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/shopping-list',
      redirect: to => ({ path: '/appraisal', query: to.query }),
    },
    {
      path: '/appraisal',
      name: 'appraisal',
      component: () => import('@/views/Appraisal.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/appraisal/shared/:token',
      name: 'shared-appraisal',
      component: () => import('@/views/SharedShoppingList.vue'),
      meta: { requiresAuth: false, titleKey: 'pageTitles.sharedAppraisal' },
    },
    {
      path: '/shopping-list/shared/:token',
      redirect: to => ({ name: 'shared-appraisal', params: { token: to.params.token } }),
    },
    {
      path: '/legal',
      name: 'legal',
      component: () => import('@/views/Legal.vue'),
      meta: { requiresAuth: false, titleKey: 'pageTitles.legal' },
    },
    {
      path: '/help',
      name: 'help',
      component: () => import('@/views/Help.vue'),
      meta: { requiresAuth: false, titleKey: 'help.title' },
    },
    {
      path: '/market',
      name: 'market',
      component: () => import('@/views/MarketBrowser.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/group-industry',
      redirect: to => ({ path: INDUSTRY_PROJECTS_PATH, query: to.query }),
      meta: { requiresAuth: true },
    },
    {
      path: '/industry/projects/:id',
      name: 'industry-project',
      component: () => import('@/views/GroupIndustry/GroupIndustryProjectPage.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/industry/stations/:locationId(\\d+)',
      name: 'industry-station',
      component: () => import('@/views/GroupIndustry/StationView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/industry/projects/:id/setup',
      name: 'industry-project-setup',
      component: () => import('@/views/GroupIndustry/ProjectSetup.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/group-industry/:id',
      name: 'group-industry-detail',
      redirect: to => ({ name: 'industry-project', params: to.params, query: to.query }),
      meta: { requiresAuth: true },
    },
    {
      path: '/industry/join/:code',
      name: 'group-industry-join',
      component: () => import('@/views/GroupIndustry/GroupIndustryJoin.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/join/:code',
      name: 'group-industry-join-shared-link',
      redirect: to => ({ name: 'group-industry-join', params: to.params, query: to.query }),
      meta: { requiresAuth: true },
    },
    {
      path: '/mining',
      redirect: MINING_OPERATIONS_PATH,
    },
    {
      path: MINING_OPERATIONS_PATH,
      name: 'mining-operations',
      component: () => import('@/views/MiningOperation/MiningOperationList.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: `${MINING_OPERATIONS_PATH}/:id(${UUID_PATTERN})`,
      name: 'mining-operation-detail',
      component: () => import('@/views/MiningOperation/MiningOperationDetail.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: `${MINING_OPERATIONS_PATH}/join/:code`,
      name: 'mining-operation-join',
      component: () => import('@/views/MiningOperation/MiningOperationJoin.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: MINING_MOONS_PATH,
      name: 'mining-moons',
      component: () => import('@/views/Mining/MiningMoons.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: MINING_STRUCTURES_PATH,
      name: 'mining-structures',
      component: () => import('@/views/Mining/MiningStructures.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: MINING_SITES_PATH,
      name: 'mining-sites',
      component: () => import('@/views/Mining/MiningSites.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: `${MINING_SITES_PATH}/:id(${UUID_PATTERN})`,
      name: 'mining-site-detail',
      component: () => import('@/views/MiningSite/MiningSiteDetail.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: MINING_ORE_VALUE_PATH,
      name: 'mining-ore-value',
      component: () => import('@/views/Mining/MiningOreValue.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: MINING_MY_MINING_PATH,
      name: 'mining-my-mining',
      component: () => import('@/views/Mining/MiningMyMining.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/mining-operations',
      redirect: formerMiningOperationsLocation,
    },
    {
      path: `/mining-operations/:id(${UUID_PATTERN})`,
      redirect: to => ({ name: 'mining-operation-detail', params: to.params, query: to.query }),
    },
    {
      path: '/mining-operations/join/:code',
      redirect: to => ({ name: 'mining-operation-join', params: to.params, query: to.query }),
    },
    {
      path: `/mining-sites/:id(${UUID_PATTERN})`,
      redirect: to => ({ name: 'mining-site-detail', params: to.params, query: to.query }),
    },
    {
      path: `${SETTINGS_PATH}/:section(${SETTINGS_SECTIONS.join('|')})?`,
      name: 'settings',
      component: () => import('@/views/Settings.vue'),
      beforeEnter: settingsSectionRequired,
      meta: { requiresAuth: true },
    },
    {
      path: `${SETTINGS_PATH}/:unknownSection`,
      redirect: settingsAccountLocation,
    },
    {
      path: '/admin',
      name: 'admin',
      component: () => import('@/views/Admin.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/:pathMatch(.*)*',
      name: 'not-found',
      component: () => import('@/views/NotFound.vue'),
      meta: { requiresAuth: false, optionalAuth: true, titleKey: 'notFound.title' },
    },
  ],
})

registerNavigationPending(router)

async function sessionRestored(authStore: ReturnType<typeof useAuthStore>, token: string): Promise<boolean> {
  authStore.setToken(token)
  try {
    await authStore.fetchUser()
  } catch {
    return false
  }
  return authStore.isAuthenticated
}

router.beforeEach(async (to, _from, next) => {
  const authStore = useAuthStore()
  const signInRequired = to.meta.requiresAuth !== false
  const sessionWanted = signInRequired || to.meta.optionalAuth === true

  if (!sessionWanted || authStore.isAuthenticated) {
    next()
    return
  }

  const withoutSession: RouteLocationRaw | undefined = signInRequired ? { name: 'login', query: { redirect: to.fullPath } } : undefined
  const continueWithoutSession = () => (withoutSession === undefined ? next() : next(withoutSession))
  const token = localStorage.getItem('jwt_token')
  if (!token) {
    continueWithoutSession()
    return
  }

  if (await sessionRestored(authStore, token)) {
    next()
    return
  }
  authStore.logout()
  continueWithoutSession()
})

router.afterEach((to, from, failure) => {
  rememberModulePage(to.path)
  if (failure) {
    return
  }
  applyDocumentTitle(to)
  if (from !== START_LOCATION && to.path !== from.path) {
    void announcePageAndFocusMain(to)
  }
})

watch(() => i18n.global.locale.value, () => {
  if (router.currentRoute.value !== START_LOCATION) {
    applyDocumentTitle(router.currentRoute.value)
  }
})

export default router
