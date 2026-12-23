import { enableAutoUnmount, mount, type VueWrapper } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ProjectSummaryBand from '@/components/group-industry/ProjectSummaryBand.vue'
import type { GroupProject, GroupProjectStatus } from '@/stores/group-industry/types'

function groupProject(overrides: Partial<GroupProject>): GroupProject {
  return {
    id: 'project',
    name: null,
    status: 'in_progress',
    shortLinkCode: 'link',
    containerNames: [],
    ownerCharacterName: 'Aria Solberg',
    ownerCorporationId: 98000001,
    membersCount: 2,
    contributionsCount: 0,
    items: [],
    totalBomValue: 0,
    fulfillmentPercent: 0,
    approvedContributionValue: 0,
    brokerFeePercent: 3.6,
    salesTaxPercent: 3.6,
    lineRentalRatesOverride: null,
    blacklistGroupIds: [],
    blacklistTypeIds: [],
    createdAt: '2026-10-20T18:30:00+00:00',
    myRole: 'member',
    myStatus: 'accepted',
    private: false,
    notes: null,
    acceptsOutsideFavoriteSystem: false,
    excludesInvention: false,
    minimumOutsideSaving: 5,
    sellStructureId: null,
    sellStructureName: null,
    ...overrides,
  }
}

function withStatus(status: GroupProjectStatus, overrides: Partial<GroupProject> = {}): GroupProject {
  return groupProject({ status, ...overrides })
}

function mountBand(projects: GroupProject[], locale: 'en' | 'fr' = 'en'): VueWrapper {
  const i18n = createI18n({ legacy: false, locale, messages: { en, fr } })
  return mount(ProjectSummaryBand, { props: { projects }, global: { plugins: [i18n] } })
}

function cell(wrapper: VueWrapper, key: string) {
  return wrapper.get(`[data-testid="summary-band-cell-${key}"]`)
}

function valueOf(wrapper: VueWrapper, key: string): string {
  return cell(wrapper, key).get('[data-testid="summary-band-value"]').text().replace(/[  ]/g, ' ')
}

enableAutoUnmount(afterEach)

describe('ProjectSummaryBand layout', () => {
  it('is one labelled band with the five cells in order and no KPI card left', () => {
    const wrapper = mountBand([groupProject({})])

    expect(wrapper.get('[role="group"]').attributes('aria-label')).toBe(en.groupIndustry.kpis.bandLabel)
    expect(wrapper.findAll('[data-testid^="summary-band-cell-"]').map(item => item.attributes('data-testid'))).toStrictEqual([
      'summary-band-cell-active',
      'summary-band-cell-selling',
      'summary-band-cell-contributions',
      'summary-band-cell-approvals',
      'summary-band-cell-pipeline',
    ])
    expect(wrapper.findAll('[data-testid="summary-band-label"]').map(item => item.text())).toStrictEqual([
      en.groupIndustry.kpis.activeProjects,
      en.groupIndustry.kpis.sellingProjects,
      en.groupIndustry.kpis.totalContributions,
      en.groupIndustry.kpis.pendingApprovals,
      en.groupIndustry.kpis.pipelineValue,
    ])
  })

  it('carries no decorative animation', () => {
    const wrapper = mountBand([groupProject({})])
    expect(wrapper.find('[data-testid="summary-band-cell-active"]').exists()).toBe(true)
    const html = wrapper.html()

    expect(html).not.toContain('card-enter')
    expect(html).not.toContain('value-reveal')
    expect(html).not.toContain('animate-pulse')
    expect(html).not.toContain('text-3xl')
  })

  it('labels the cells in French', () => {
    const wrapper = mountBand([groupProject({})], 'fr')

    expect(wrapper.get('[role="group"]').attributes('aria-label')).toBe(fr.groupIndustry.kpis.bandLabel)
    expect(cell(wrapper, 'active').text()).toContain(fr.groupIndustry.kpis.activeProjects)
    expect(cell(wrapper, 'pipeline').text()).toContain('coût matériaux estimé')
  })
})

describe('ProjectSummaryBand counts', () => {
  it('counts only the projects in production as active and only the projects selling as selling', () => {
    const wrapper = mountBand([
      withStatus('draft'),
      withStatus('published'),
      withStatus('in_progress'),
      withStatus('in_progress', { id: 'second' }),
      withStatus('selling'),
      withStatus('completed'),
    ])

    expect(valueOf(wrapper, 'active')).toBe('2')
    expect(valueOf(wrapper, 'selling')).toBe('1')
    expect(cell(wrapper, 'active').text()).toContain('in production')
  })

  it('shows a known zero when nothing is selling', () => {
    const wrapper = mountBand([withStatus('in_progress')])

    expect(valueOf(wrapper, 'selling')).toBe('0')
    expect(cell(wrapper, 'selling').attributes('data-unknown')).toBeUndefined()
  })

  it('adds the pending contributions of the projects the viewer administers and ignores the hidden counts', () => {
    const wrapper = mountBand([
      groupProject({ id: 'sabre', myRole: 'owner', pendingContributionCount: 3 }),
      groupProject({ id: 'jackdaw', myRole: 'admin', pendingContributionCount: 2 }),
      groupProject({ id: 'ishtar', myRole: 'member', pendingContributionCount: null }),
    ])

    expect(valueOf(wrapper, 'approvals')).toBe('5')
  })
})

describe('ProjectSummaryBand total contributions', () => {
  it('adds the approved contribution values and ignores the BOM value', () => {
    const wrapper = mountBand([
      groupProject({ id: 'sabre', approvedContributionValue: 1_250_000, totalBomValue: 9_000_000 }),
      groupProject({ id: 'jackdaw', approvedContributionValue: 250_000, totalBomValue: null }),
    ])

    expect(valueOf(wrapper, 'contributions')).toBe('1.50 M')
    expect(cell(wrapper, 'contributions').text()).not.toContain('partial')
  })

  it('shows a partial sum with the number of projects without a value inside the value itself', () => {
    const wrapper = mountBand([
      groupProject({ id: 'sabre', approvedContributionValue: 1_250_000 }),
      groupProject({ id: 'jackdaw', approvedContributionValue: null }),
      groupProject({ id: 'ishtar', approvedContributionValue: null }),
    ])

    const value = cell(wrapper, 'contributions').get('[data-testid="summary-band-value"]')
    expect(value.text()).toContain('1.25 M')
    expect(value.text()).toContain('partial: 2 without value')
  })

  it('shows the total as unknown, never as zero, when no project has a known value', () => {
    const wrapper = mountBand([groupProject({ id: 'jackdaw', approvedContributionValue: null })])

    const contributions = cell(wrapper, 'contributions')
    expect(contributions.attributes('data-unknown')).toBe('true')
    expect(contributions.get('[data-testid="summary-band-value"]').text()).not.toMatch(/^0/)
  })

  it('shows 0 when the listed projects have no contribution at all', () => {
    const wrapper = mountBand([groupProject({ id: 'sabre', approvedContributionValue: 0 })])

    expect(valueOf(wrapper, 'contributions')).toBe('0')
  })
})

describe('ProjectSummaryBand pipeline value', () => {
  it('adds the known BOM values of the projects that are not completed', () => {
    const wrapper = mountBand([
      withStatus('in_progress', { id: 'sabre', totalBomValue: 3_000_000 }),
      withStatus('selling', { id: 'jackdaw', totalBomValue: 1_000_000 }),
      withStatus('completed', { id: 'ishtar', totalBomValue: 9_000_000 }),
    ])

    expect(valueOf(wrapper, 'pipeline')).toBe('4.00 M')
    expect(cell(wrapper, 'pipeline').text()).toContain('estimated material cost')
    expect(cell(wrapper, 'pipeline').text()).not.toContain('sell value')
  })

  it('shows a partial pipeline with the count of projects without a value, completed projects excluded from that count', () => {
    const wrapper = mountBand([
      withStatus('in_progress', { id: 'sabre', totalBomValue: 5_000_000 }),
      withStatus('in_progress', { id: 'jackdaw', totalBomValue: null }),
      withStatus('selling', { id: 'ishtar', totalBomValue: null }),
      withStatus('completed', { id: 'caracal', totalBomValue: null }),
    ])

    const value = cell(wrapper, 'pipeline').get('[data-testid="summary-band-value"]')
    expect(value.text()).toContain('5.00 M')
    expect(value.text()).toContain('partial: 2 without value')
  })

  it('shows the pipeline as unknown, never as zero, when no open project has a known value', () => {
    const wrapper = mountBand([withStatus('in_progress', { id: 'jackdaw', totalBomValue: null })])

    expect(cell(wrapper, 'pipeline').attributes('data-unknown')).toBe('true')
  })

  it('translates the partial mention in French', () => {
    const wrapper = mountBand([
      withStatus('in_progress', { id: 'sabre', totalBomValue: 5_000_000 }),
      withStatus('in_progress', { id: 'jackdaw', totalBomValue: null }),
    ], 'fr')

    expect(cell(wrapper, 'pipeline').text()).toContain('partiel : 1 sans valeur')
  })
})
