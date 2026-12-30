import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import AccountSettings from '@/components/settings/AccountSettings.vue'
import { apiRequest } from '@/services/api'
import { deferred } from '../deferred'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const sources = import.meta.glob('../../src/**/*.vue', { query: '?raw', import: 'default', eager: true }) as Record<string, string>

const CONTENT_ZONES_WITH_SKELETONS = [
  'src/components/ledger/PveTab.vue',
  'src/components/ledger/EscalationsTab.vue',
  'src/components/assets/ContractsTab.vue',
  'src/views/Characters.vue',
  'src/views/Admin.vue',
  'src/views/SharedShoppingList.vue',
  'src/components/settings/AccountSettings.vue',
  'src/views/Login.vue',
  'src/layouts/MainLayout.vue',
]

const SMALL_SPINNER_SIZES = ['xs', 'xs+', 'sm']
const LARGE_RAW_SPINNER = /<svg[^>]*class="[^"]*\bw-(?:5|6|8|10|12|16)\b[^"]*\banimate-spin\b|<svg[^>]*class="[^"]*\banimate-spin\b[^"]*\bw-(?:5|6|8|10|12|16)\b/
const CSS_RING_SPINNER = /<div[^>]*class="[^"]*\bborder-t-[^"]*\banimate-spin\b/
const SKELETON_COMPONENT = /import Skeleton(?:Rows|Card|Kpi|Block) from '@\/components\/common\/Skeleton/
const SKELETON_STATUS = '[role="status"]'
const SKELETON_ROW = '[data-testid="skeleton-row"]'

function sourceOf(path: string): string {
  const source = sources[`../../${path}`]
  if (source === undefined) throw new Error(`${path} is not a Vue source of the app`)
  return source
}

function largeLoadingSpinners(source: string): string[] {
  return [...source.matchAll(/<LoadingSpinner\b[^>]*>/g)]
    .map(match => match[0])
    .filter(tag => !SMALL_SPINNER_SIZES.some(size => tag.includes(`size="${size}"`)))
}

describe('content loading states outside the module lots', () => {
  describe.each(CONTENT_ZONES_WITH_SKELETONS)('%s', (path) => {
    it('shows a skeleton in the content zone instead of a spinner', () => {
      const source = sourceOf(path)

      expect(source).toMatch(SKELETON_COMPONENT)
      expect(largeLoadingSpinners(source)).toEqual([])
      expect(source).not.toMatch(LARGE_RAW_SPINNER)
      expect(source).not.toMatch(CSS_RING_SPINNER)
    })
  })

  it('keeps the spinner of the button that adds a character', () => {
    expect(sourceOf('src/views/Characters.vue')).toContain('<svg v-if="isLoading" class="w-4 h-4 animate-spin"')
  })

  it('keeps the spinners of the buttons that scan the PVE contracts and loot', () => {
    const source = sourceOf('src/components/ledger/PveTab.vue')

    expect(source).toContain('<svg v-if="scanning.isScanning.value" class="w-4 h-4 animate-spin"')
    expect(source).toContain('v-if="scanning.isScanningLoot.value" class="w-4 h-4 animate-spin"')
  })

  it('keeps the spinners of the appraisal analyze and share buttons', () => {
    expect(sourceOf('src/components/appraisal/AppraisalInputPanel.vue')).toContain('<LoadingSpinner v-if="props.isLoading" size="sm" />')
    expect(sourceOf('src/components/appraisal/AppraisalActions.vue')).toContain('<LoadingSpinner v-if="props.isSharing" size="sm" />')
  })

  it('keeps the spinner of the sync in progress of the assets', () => {
    expect(sourceOf('src/components/assets/AssetsEmptyState.vue')).toContain('animate-spin')
  })
})

describe('AccountSettings while the corporation settings are loading', () => {
  enableAutoUnmount(afterEach)

  beforeEach(() => {
    vi.mocked(apiRequest).mockReset()
  })

  function mountAccountSettings() {
    return mount(AccountSettings, {
      global: {
        plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })],
        stubs: { StartupRefreshSettings: true, AnalyticsSettings: true, CorpVisibilityPanel: true },
      },
    })
  }

  it('draws a skeleton labelled for assistive technology and no spinner', async () => {
    vi.mocked(apiRequest).mockReturnValue(deferred<unknown>().promise)

    const wrapper = mountAccountSettings()
    await flushPromises()

    expect(wrapper.find(SKELETON_STATUS).text()).toContain(en.settings.account.loading)
    expect(wrapper.findAll(SKELETON_ROW).length).toBeGreaterThan(0)
    expect(wrapper.find('svg.animate-spin').exists()).toBe(false)
  })

  it('shows the unavailable message once the load answered without a director role', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ isDirector: false })

    const wrapper = mountAccountSettings()
    await flushPromises()

    expect(wrapper.find(SKELETON_STATUS).exists()).toBe(false)
    expect(wrapper.find('[data-testid="settings-account-unavailable"]').exists()).toBe(true)
  })
})
