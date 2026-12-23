import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import SharedShoppingList from '@/views/SharedShoppingList.vue'
import AppraisalResultsTable from '@/components/appraisal/AppraisalResultsTable.vue'
import AppraisalActions from '@/components/appraisal/AppraisalActions.vue'
import type { SharedAppraisalItem, SharedAppraisalTotals } from '@/components/appraisal/sharedAppraisal'
import { present } from '../present'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: vi.fn(() => ({ params: { token: 'shared-token' } })) as never,
}))

const UNKNOWN_TYPE_NAME = 'Mystery Ore'
const MISSING_VOLUME_WARNING = 'Unknown volume in the SDE for:'
const APPRAISAL_ROUTE = { name: 'appraisal' }

function appraisalItem(overrides: Partial<SharedAppraisalItem>): SharedAppraisalItem {
  return {
    typeId: 35,
    typeName: 'Pyerite',
    quantity: 10,
    volume: 2,
    totalVolume: 20,
    sellPrice: 1000,
    sellTotal: 10000,
    buyPrice: 900,
    buyTotal: 9000,
    splitPrice: 950,
    splitTotal: 9500,
    sellPriceWeighted: null,
    sellTotalWeighted: null,
    buyPriceWeighted: null,
    buyTotalWeighted: null,
    splitPriceWeighted: null,
    splitTotalWeighted: null,
    sellCoverage: null,
    buyCoverage: null,
    ...overrides,
  }
}

function totals(volume: number | null): SharedAppraisalTotals {
  return {
    sellTotal: 10000,
    buyTotal: 9000,
    splitTotal: 9500,
    volume,
    sellTotalWeighted: null,
    buyTotalWeighted: null,
    splitTotalWeighted: null,
  }
}

type Locale = 'en' | 'fr'

function mountView(locale: Locale = 'en') {
  const i18n = createI18n({ legacy: false, locale, messages: { en, fr } })
  return mount(SharedShoppingList, {
    global: { plugins: [i18n], stubs: { OpenInGameButton: true, RouterLink: RouterLinkStub } },
  })
}

async function mountSharedList(items: SharedAppraisalItem[], volume: number | null, options: { notFound?: string[], locale?: Locale, splitTotalWeighted?: number } = {}) {
  const body = {
    token: 'shared-token',
    items,
    notFound: options.notFound ?? [],
    totals: { ...totals(volume), splitTotalWeighted: options.splitTotalWeighted ?? null },
    transportCostPerM3: 1200,
    structureId: null,
    structureName: null,
    createdAt: '2026-10-18T10:00:00Z',
    expiresAt: '2026-10-25T10:00:00Z',
  }
  vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify(body), { status: 200 })))
  const wrapper = mountView(options.locale)
  await flushPromises()
  return wrapper
}

async function mountExpiredSharedList() {
  vi.stubGlobal('fetch', vi.fn(async () => new Response('{}', { status: 404 })))
  const wrapper = mountView()
  await flushPromises()
  return wrapper
}

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('SharedShoppingList', () => {
  it('tells that the shared appraisal does not exist or has expired when the token is unknown', async () => {
    const wrapper = await mountExpiredSharedList()

    expect(wrapper.find('p.text-red-400').text()).toBe('This shared appraisal does not exist or has expired.')
  })

  it('names the shared item whose total volume is unknown in a warning', async () => {
    const wrapper = await mountSharedList(
      [appraisalItem({ typeId: 34, typeName: UNKNOWN_TYPE_NAME, volume: null, totalVolume: null }), appraisalItem({})],
      null,
    )
    expect(wrapper.text()).toContain(`${MISSING_VOLUME_WARNING} ${UNKNOWN_TYPE_NAME}.`)
    expect(wrapper.text()).not.toContain(`${MISSING_VOLUME_WARNING} Pyerite`)
  })

  it('shows no warning for a list saved before the fix where every volume is known', async () => {
    const wrapper = await mountSharedList([appraisalItem({})], 20)
    expect(wrapper.text()).toContain('Pyerite')
    expect(wrapper.text()).not.toContain(MISSING_VOLUME_WARNING)
  })

  it('shows the item volume and the total volume as unknown, never as 0', async () => {
    const wrapper = await mountSharedList(
      [appraisalItem({ typeId: 34, typeName: UNKNOWN_TYPE_NAME, volume: null, totalVolume: null }), appraisalItem({})],
      null,
    )
    expect(wrapper.findAll('tbody tr')[0]?.findAll('td')[2]?.text()).toBe('Unknown')
    expect(wrapper.find('tfoot').findAll('td')[2]?.text()).toBe('Unknown')
    expect(wrapper.text()).not.toMatch(/(^|[^\d,.])0 m/)
  })

  it('lists the names that were not found', async () => {
    const wrapper = await mountSharedList([appraisalItem({})], 20, { notFound: ['Tritanium Typo'] })
    expect(wrapper.text()).toContain('1 item(s) not found')
    expect(wrapper.text()).toContain('Tritanium Typo')
  })
})

describe('SharedShoppingList results table', () => {
  it('uses the results table of the Appraisal page', async () => {
    const wrapper = await mountSharedList([appraisalItem({})], 20)

    expect(wrapper.findComponent(AppraisalResultsTable).exists()).toBe(true)
  })

  it('shows the item in the Jita price columns with its total volume in the footer', async () => {
    const wrapper = await mountSharedList([appraisalItem({})], 20)

    expect(wrapper.find('thead').text()).toContain('Unit Price')
    expect(wrapper.findAll('tbody tr')[0]?.text()).toContain('Pyerite')
    expect(wrapper.find('tfoot').findAll('td')[2]?.text()).toBe('20 m3')
  })

  it('keeps the table read-only: the share action is gone and the copy action stays', async () => {
    const wrapper = await mountSharedList([appraisalItem({})], 20)

    const buttonLabels = wrapper.findAll('button').map(button => button.text())
    expect(wrapper.findComponent(AppraisalActions).props('readOnly')).toBe(true)
    expect(buttonLabels).toContain(en.appraisal.copyTable)
    expect(buttonLabels).not.toContain(en.common.actions.share)
  })
})

describe('SharedShoppingList split value', () => {
  it('keeps the split value of the shared appraisal above the table', async () => {
    const wrapper = await mountSharedList([appraisalItem({})], 20)

    const splitValue = wrapper.find('[data-testid="shared-split-value"]')
    expect(splitValue.exists()).toBe(true)
    expect(splitValue.text()).toContain(en.appraisal.splitValue)
    expect(splitValue.text()).toContain('9.50 K')
    expect(splitValue.text()).not.toContain(en.appraisal.bestPrice)
  })

  it('shows the weighted split value first and the best price split under it', async () => {
    const wrapper = await mountSharedList([appraisalItem({})], 20, { splitTotalWeighted: 9400 })

    const splitValue = wrapper.find('[data-testid="shared-split-value"]')
    expect(splitValue.exists()).toBe(true)
    expect(splitValue.text()).toContain('9.40 K')
    expect(splitValue.text()).toContain(`${en.appraisal.bestPrice}: 9.50 K`)
  })
})

describe('SharedShoppingList page chrome', () => {
  it('links to the Appraisal page with a router link instead of a reloading anchor', async () => {
    const wrapper = await mountSharedList([appraisalItem({})], 20)

    const links = wrapper.findAllComponents(RouterLinkStub)
    expect(links).toHaveLength(1)
    expect(present(links[0]).props('to')).toEqual(APPRAISAL_ROUTE)
    expect(wrapper.find('a[href="/appraisal"]').exists()).toBe(false)
  })

  it('offers the router link on the expired page too', async () => {
    const wrapper = await mountExpiredSharedList()

    const links = wrapper.findAllComponents(RouterLinkStub)
    expect(links).toHaveLength(1)
    expect(present(links[0]).props('to')).toEqual(APPRAISAL_ROUTE)
    expect(wrapper.find('a[href="/appraisal"]').exists()).toBe(false)
  })

  it('shows a plain page title, without a gradient', async () => {
    const wrapper = await mountSharedList([appraisalItem({})], 20)

    const title = wrapper.find('h1')
    expect(title.text()).toBe('Shared Appraisal')
    expect(title.classes()).not.toContain('text-transparent')
    expect(title.classes()).not.toContain('bg-clip-text')
  })

  it('writes the subtitle and the footer through the translations', async () => {
    const wrapper = await mountSharedList([appraisalItem({})], 20)

    expect(wrapper.text()).not.toContain('Utilitaires pour EVE Online')
    expect(wrapper.text()).toContain(en.shopping.sharedSubtitle)
    expect(wrapper.text()).toContain(en.shopping.sharedFooter)
  })

  it('names the tool « Évaluateur » everywhere in French, never « appraisal »', async () => {
    const wrapper = await mountSharedList([appraisalItem({})], 20, { locale: 'fr' })

    expect(wrapper.text()).toContain('Évaluateur')
    expect(wrapper.text()).not.toMatch(/appraisal/i)
    expect(wrapper.text()).toContain(fr.shopping.sharedFooter)
  })

  it('names the tool « Évaluateur » on the French expired page too', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => new Response('{}', { status: 404 })))
    const wrapper = mountView('fr')
    await flushPromises()

    expect(wrapper.text()).not.toMatch(/appraisal/i)
    expect(wrapper.text()).toContain('Évaluateur')
  })
})
