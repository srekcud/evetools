import { enableAutoUnmount, flushPromises, mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import MineralPlanPanel from '@/components/group-industry/MineralPlanPanel.vue'
import { apiRequest } from '@/services/api'
import type { MineralPlanUnavailableReason, ProjectMineralPlan } from '@/stores/group-industry/types'
import {
  COMPRESSED_PYROXERES_TYPE_ID,
  COMPRESSED_SCORDITE_TYPE_ID,
  COMPRESSED_VELDSPAR_LINE,
  COMPRESSED_VELDSPAR_TYPE_ID,
  ISOGEN_TYPE_ID,
  MEXALLON_DIRECT_LINE,
  MEXALLON_TYPE_ID,
  mineralPlanOf,
  oreMixOf,
  TRITANIUM_SURPLUS_LINE,
  TRITANIUM_TYPE_ID,
  unavailableMineralPlanOf,
} from '../../mineralPlanFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PROJECT_ID = 'project-ishtar-batch'
const PLAN_PATH = `/industry/projects/${PROJECT_ID}/mineral-plan`
const PLAN_PATH_WITH_TAX = `${PLAN_PATH}?refineryTaxPercent=3.5`
const BLANK = new RegExp('[\\u00a0\\u202f]', 'g')

const i18n = createI18n({ legacy: false, locale: 'fr', messages: { en, fr } })

function text(key: string, params: Record<string, unknown> = {}): string {
  return i18n.global.t(key, params)
}

function answerReads(plans: ProjectMineralPlan[]): void {
  let reads = 0
  vi.mocked(apiRequest).mockImplementation((async (endpoint: string, options?: RequestInit) => {
    if (options?.method === 'POST') return { id: PROJECT_ID, plan: JSON.parse(String(options.body)).plan }
    const answer = plans[Math.min(reads, plans.length - 1)]
    reads += 1
    if (!endpoint.startsWith(PLAN_PATH)) throw new Error(`unexpected read ${endpoint}`)
    return answer
  }) as never)
}

async function mountPanel(plans: ProjectMineralPlan[], canChoose = true): Promise<VueWrapper> {
  answerReads(plans)
  setActivePinia(createPinia())
  const wrapper = mount(MineralPlanPanel, {
    props: { projectId: PROJECT_ID, canChoose },
    global: { plugins: [i18n], stubs: { RouterLink: RouterLinkStub } },
  })
  await flushPromises()
  return wrapper
}

function requests(): string[] {
  return vi.mocked(apiRequest).mock.calls.map(([endpoint, options]) => `${options?.method ?? 'GET'} ${endpoint}`)
}

function cellText(wrapper: VueWrapper, testId: string): string {
  const found = wrapper.find(`[data-testid="${testId}"]`)
  return found.exists() ? found.text().replace(BLANK, ' ') : 'absent'
}

function showsUnknownMarker(wrapper: VueWrapper, testId: string): boolean {
  const found = wrapper.find(`[data-testid="${testId}"]`)
  return found.exists() && found.find(`[title="${fr.common.unknownValue}"]`).exists()
}

function pressed(wrapper: VueWrapper, choice: 'minerals' | 'ore-mix'): string | undefined {
  return wrapper.find(`[data-testid="mineral-plan-choice-${choice}"]`).attributes('aria-pressed')
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
})

describe('MineralPlanPanel', () => {
  it('announces that the mineral quantities are a maximum when the consumption of the started jobs is unknown', async () => {
    const unknown = await mountPanel([{ ...mineralPlanOf(PROJECT_ID), startedJobConsumptionUnknown: true }])

    expect(unknown.get('[data-testid="mineral-plan-consumption-unknown"]').text()).toBe(fr.groupIndustry.materialSourcing.consumptionUnknown)

    const known = await mountPanel([mineralPlanOf(PROJECT_ID)])

    expect(known.find('[data-testid="mineral-plan-consumption-unknown"]').exists()).toBe(false)
  })

  it('shows the minerals plan and the ore mix plan side by side with their delivered cost and volume, the minerals plan being the one chosen', async () => {
    const wrapper = await mountPanel([mineralPlanOf(PROJECT_ID)])

    expect(apiRequest).toHaveBeenCalledExactlyOnceWith(PLAN_PATH)
    expect(cellText(wrapper, 'mineral-plan-minerals-cost')).toContain('1,23 B')
    expect(cellText(wrapper, 'mineral-plan-minerals-volume')).toContain('630 000')
    expect(cellText(wrapper, 'mineral-plan-ore-mix-cost')).toContain('758,40 M')
    expect(cellText(wrapper, 'mineral-plan-ore-mix-volume')).toContain('118 250')
    expect([pressed(wrapper, 'minerals'), pressed(wrapper, 'ore-mix')]).toEqual(['true', 'false'])
  })

  it('marks a mineral bought directly with no known market as unknown', async () => {
    const wrapper = await mountPanel([mineralPlanOf(PROJECT_ID, { oreMix: oreMixOf({ direct: [{ ...MEXALLON_DIRECT_LINE, market: 'unknown' }] }) })])

    const market = wrapper.get(`[data-testid="mineral-plan-direct-${MEXALLON_TYPE_ID}-market"]`)

    expect(market.text()).toContain(text('groupIndustry.materialSourcing.side.unknown'))
    expect(market.classes()).toContain('border-dashed')
  })

  it('lists the ore to buy with lots, quantity, volume, delivered cost and market, the minerals bought as they are, and the surplus with its value and the indicative net cost', async () => {
    const wrapper = await mountPanel([mineralPlanOf(PROJECT_ID)])

    const veldspar = (part: string) => cellText(wrapper, `mineral-plan-ore-${COMPRESSED_VELDSPAR_TYPE_ID}-${part}`)
    expect(wrapper.get(`[data-testid="mineral-plan-ore-${COMPRESSED_VELDSPAR_TYPE_ID}"]`).text()).toContain('Compressed Veldspar')
    expect(veldspar('lots')).toContain('4 120')
    expect(veldspar('quantity')).toContain('412 000')
    expect(veldspar('volume')).toContain('4 944')
    expect(veldspar('cost')).toContain('420,30 M')
    expect(veldspar('market')).toContain(text('groupIndustry.materialSourcing.side.jita'))
    expect(veldspar('fallback')).toBe('absent')

    const scordite = (part: string) => cellText(wrapper, `mineral-plan-ore-${COMPRESSED_SCORDITE_TYPE_ID}-${part}`)
    expect(scordite('lots')).toContain('2 650')
    expect(scordite('quantity')).toContain('265 000')
    expect(scordite('volume')).toContain('3 975,5')
    expect(scordite('cost')).toContain('338,10 M')
    expect(scordite('market')).toContain(text('groupIndustry.materialSourcing.side.structure'))

    const pyroxeres = (part: string) => cellText(wrapper, `mineral-plan-ore-${COMPRESSED_PYROXERES_TYPE_ID}-${part}`)
    expect(pyroxeres('market')).toContain(text('groupIndustry.materialSourcing.side.jita'))
    expect(pyroxeres('fallback')).toContain(text('groupIndustry.materialSourcing.structureFallback'))

    expect(cellText(wrapper, `mineral-plan-direct-${MEXALLON_TYPE_ID}-quantity`)).toContain('2 400 000')
    expect(cellText(wrapper, `mineral-plan-direct-${MEXALLON_TYPE_ID}-cost`)).toContain('281,60 M')
    expect(cellText(wrapper, `mineral-plan-direct-${MEXALLON_TYPE_ID}-market`)).toContain(text('groupIndustry.materialSourcing.side.structure'))
    expect(cellText(wrapper, `mineral-plan-direct-${ISOGEN_TYPE_ID}-quantity`)).toContain('640 000')
    expect(cellText(wrapper, `mineral-plan-direct-${ISOGEN_TYPE_ID}-cost`)).toContain('54,40 M')
    expect(cellText(wrapper, `mineral-plan-direct-${ISOGEN_TYPE_ID}-market`)).toContain(text('groupIndustry.materialSourcing.side.jita'))

    expect(cellText(wrapper, `mineral-plan-surplus-${TRITANIUM_TYPE_ID}-quantity`)).toContain('1 350 000')
    expect(cellText(wrapper, `mineral-plan-surplus-${TRITANIUM_TYPE_ID}-value`)).toContain('6,75 M')
    expect(cellText(wrapper, 'mineral-plan-ore-mix-surplus-value')).toContain('6,75 M')
    expect(cellText(wrapper, 'mineral-plan-ore-mix-net-cost')).toContain('751,65 M')
  })

  it('flags the ore mix as excluding the refinery tax until a tax is typed, then reads the plan again with that tax and drops the flag', async () => {
    const withTax = mineralPlanOf(PROJECT_ID, { oreMix: oreMixOf({ excludesRefineryTax: false, refineryTax: 26_544_000, deliveredCost: 784_944_000 }) })
    const wrapper = await mountPanel([mineralPlanOf(PROJECT_ID), withTax])

    expect(cellText(wrapper, 'mineral-plan-excludes-tax')).toContain(text('groupIndustry.mineralPlan.excludesRefineryTax'))
    expect((wrapper.get('[data-testid="mineral-plan-tax-input"]').element as HTMLInputElement).value).toBe('')

    await wrapper.get('[data-testid="mineral-plan-tax-input"]').setValue('3.5')
    await wrapper.get('[data-testid="mineral-plan-tax-input"]').trigger('change')
    await flushPromises()

    expect(requests().slice(-1)).toEqual([`GET ${PLAN_PATH_WITH_TAX}`])
    expect(cellText(wrapper, 'mineral-plan-excludes-tax')).toBe('absent')
    expect(cellText(wrapper, 'mineral-plan-ore-mix-cost')).toContain('784,94 M')
  })

  it('lets the owner or an administrator choose the ore mix plan: posts the choice, then reads the plan again', async () => {
    const chosen = mineralPlanOf(PROJECT_ID, { choice: 'ore_mix' })
    const wrapper = await mountPanel([mineralPlanOf(PROJECT_ID), chosen])

    await wrapper.get('[data-testid="mineral-plan-choice-ore-mix"]').trigger('click')
    await flushPromises()

    expect(requests()).toEqual([`GET ${PLAN_PATH}`, `POST ${PLAN_PATH}`, `GET ${PLAN_PATH}`])
    expect(vi.mocked(apiRequest).mock.calls[1]).toEqual([PLAN_PATH, { method: 'POST', body: JSON.stringify({ plan: 'ore_mix' }) }])
    expect([pressed(wrapper, 'minerals'), pressed(wrapper, 'ore-mix')]).toEqual(['false', 'true'])
  })

  it('greys the selector out for a plain member and sends nothing when the ore mix plan is clicked', async () => {
    const wrapper = await mountPanel([mineralPlanOf(PROJECT_ID)], false)

    const buttons = ['minerals', 'ore-mix'].map(choice => (wrapper.get(`[data-testid="mineral-plan-choice-${choice}"]`).element as HTMLButtonElement).disabled)
    await wrapper.get('[data-testid="mineral-plan-choice-ore-mix"]').trigger('click')
    await flushPromises()

    expect(buttons).toEqual([true, true])
    expect(requests()).toEqual([`GET ${PLAN_PATH}`])
    expect(pressed(wrapper, 'minerals')).toBe('true')
  })

  it('shows the minerals plan alone when the reprocessing profile is missing, with a link to the reprocessing profile and the ore mix choice disabled', async () => {
    const wrapper = await mountPanel([unavailableMineralPlanOf(PROJECT_ID, 'profile_missing')])

    expect(cellText(wrapper, 'mineral-plan-minerals-cost')).toContain('1,23 B')
    expect(cellText(wrapper, 'mineral-plan-ore-mix-cost')).toBe('absent')
    expect(cellText(wrapper, 'mineral-plan-unavailable')).toContain(text('groupIndustry.mineralPlan.unavailable.profile_missing'))
    const link = wrapper.findAllComponents(RouterLinkStub).find(candidate => candidate.attributes('data-testid') === 'mineral-plan-profile-link')
    expect(link?.props('to')).toEqual({ name: 'mining-ore-value' })
    expect(link?.text()).toContain(text('groupIndustry.mineralPlan.openProfile'))
    expect((wrapper.get('[data-testid="mineral-plan-choice-ore-mix"]').element as HTMLButtonElement).disabled).toBe(true)
  })

  it('gives each of the other unavailable reasons its own message and no profile link', async () => {
    const reasons: MineralPlanUnavailableReason[] = ['profile_failed', 'profile_levels_unknown', 'uncovered_mineral']
    const shown: Record<string, string> = {}
    for (const reason of reasons) {
      const wrapper = await mountPanel([unavailableMineralPlanOf(PROJECT_ID, reason)])
      shown[reason] = `${cellText(wrapper, 'mineral-plan-unavailable')}|${wrapper.find('[data-testid="mineral-plan-profile-link"]').exists()}`
    }

    expect(shown).toEqual({
      profile_failed: `${text('groupIndustry.mineralPlan.unavailable.profile_failed')}|false`,
      profile_levels_unknown: `${text('groupIndustry.mineralPlan.unavailable.profile_levels_unknown')}|false`,
      uncovered_mineral: `${text('groupIndustry.mineralPlan.unavailable.uncovered_mineral')}|false`,
    })
  })

  it('names the ore families whose skill level is unknown and counts the ores without a price, next to the no usable ore message', async () => {
    const wrapper = await mountPanel([unavailableMineralPlanOf(PROJECT_ID, 'no_usable_ore', {
      unpricedOreCount: 5,
      unknownFamilies: [
        { skillTypeId: 12_196, skillName: 'Simple Ore Processing' },
        { skillTypeId: 46_152, skillName: 'Coherent Ore Processing' },
        { skillTypeId: 12_189, skillName: 'Variegated Ore Processing' },
      ],
    })])

    expect(cellText(wrapper, 'mineral-plan-unavailable')).toContain(text('groupIndustry.mineralPlan.unavailable.no_usable_ore'))
    const families = cellText(wrapper, 'mineral-plan-unknown-families')
    expect(['Simple Ore Processing', 'Coherent Ore Processing', 'Variegated Ore Processing'].filter(name => !families.includes(name))).toEqual([])
    expect(cellText(wrapper, 'mineral-plan-unpriced-ores')).toContain(text('groupIndustry.mineralPlan.unpricedOres', { count: 5 }))
  })

  it('does not show the block at all when the project has no mineral to source', async () => {
    const wrapper = await mountPanel([unavailableMineralPlanOf(PROJECT_ID, 'no_mineral')])

    expect(wrapper.find('[data-testid="mineral-plan"]').exists()).toBe(false)
    expect(wrapper.text()).toBe('')
  })

  it('shows an unknown marker, never 0, for every cost, volume and value the API leaves null', async () => {
    const wrapper = await mountPanel([mineralPlanOf(PROJECT_ID, {
      minerals: { deliveredCost: null, volume: null, missingData: [] },
      oreMix: oreMixOf({
        deliveredCost: null,
        volume: null,
        surplusValue: null,
        indicativeNetCost: null,
        ores: [{ ...COMPRESSED_VELDSPAR_LINE, deliveredCost: null, volume: null }],
        direct: [{ ...MEXALLON_DIRECT_LINE, deliveredCost: null }],
        surplus: [{ ...TRITANIUM_SURPLUS_LINE, jitaBuyValue: null }],
      }),
    })])

    const testIds = [
      'mineral-plan-minerals-cost',
      'mineral-plan-minerals-volume',
      'mineral-plan-ore-mix-cost',
      'mineral-plan-ore-mix-volume',
      'mineral-plan-ore-mix-surplus-value',
      'mineral-plan-ore-mix-net-cost',
      `mineral-plan-ore-${COMPRESSED_VELDSPAR_TYPE_ID}-cost`,
      `mineral-plan-ore-${COMPRESSED_VELDSPAR_TYPE_ID}-volume`,
      `mineral-plan-direct-${MEXALLON_TYPE_ID}-cost`,
      `mineral-plan-surplus-${TRITANIUM_TYPE_ID}-value`,
    ]
    expect(testIds.filter(testId => !showsUnknownMarker(wrapper, testId) || /\d/.test(cellText(wrapper, testId)))).toEqual([])
  })

  it('shows the error of a failed read instead of the plans', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('boom'))
    setActivePinia(createPinia())
    const wrapper = mount(MineralPlanPanel, { props: { projectId: PROJECT_ID, canChoose: true }, global: { plugins: [i18n] } })
    await flushPromises()

    expect(cellText(wrapper, 'mineral-plan-error')).toContain('boom')
    expect(cellText(wrapper, 'mineral-plan-error')).toContain(text('groupIndustry.mineralPlan.loadError'))
    expect(cellText(wrapper, 'mineral-plan-minerals-cost')).toBe('absent')
  })
})
