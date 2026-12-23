import { enableAutoUnmount, mount, type VueWrapper } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import AdminKpiGrid from '@/components/admin/AdminKpiGrid.vue'

enableAutoUnmount(afterEach)

type KpiScope = 'operations' | 'users' | 'statistics'

const kpi = en.admin.kpi

const LABELS_BY_SCOPE: Record<KpiScope, string[]> = {
  operations: [kpi.invalidAuth, kpi.expiring24h, kpi.expired, kpi.syncScope, kpi.queue, kpi.failed],
  users: [en.admin.users, kpi.validAuth, kpi.active7d, kpi.active30d, kpi.characters, kpi.tokens, kpi.tokensHealthy],
  statistics: [
    kpi.assets,
    kpi.activeProjects,
    kpi.esiJobs,
    kpi.structures,
    kpi.notifications,
    kpi.unread,
    kpi.pushSubs,
    kpi.historyTypes,
    kpi.alertsActive,
    kpi.alertsTriggered,
    kpi.favorites,
  ],
}

const SCOPES: KpiScope[] = ['operations', 'users', 'statistics']

function mountGrid(scope: KpiScope): VueWrapper {
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } })
  return mount(AdminKpiGrid, { props: { stats: null, queues: null, scope }, global: { plugins: [i18n] } })
}

function tileLabels(wrapper: VueWrapper): string[] {
  return wrapper.findAll('[data-testid="summary-band-label"]').map(label => label.text())
}

const BANDS_BY_SCOPE: Record<KpiScope, number> = { operations: 1, users: 2, statistics: 3 }

function mountWithData(scope: KpiScope): VueWrapper {
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } })
  const stats = { users: { total: 12, invalid: 3 }, tokens: { expired: 0 }, characters: { total: 20 } }
  const queues = { queues: { async: 7, failed: 2 } }
  return mount(AdminKpiGrid, { props: { stats: stats as never, queues: queues as never, scope }, global: { plugins: [i18n] } })
}

function valueOf(wrapper: VueWrapper, label: string): string {
  const cell = wrapper.findAll('[data-testid^="summary-band-cell-"]').find(candidate => candidate.find('[data-testid="summary-band-label"]').text() === label)
  if (cell === undefined) throw new Error(`No summary band cell labelled ${label}`)
  return cell.find('[data-testid="summary-band-value"]').text().replace(/\s+/g, ' ')
}

describe('AdminKpiGrid scopes', () => {
  it.each(SCOPES)('shows exactly the %s tiles', scope => {
    const labels = tileLabels(mountGrid(scope))

    expect([...labels].sort()).toEqual([...LABELS_BY_SCOPE[scope]].sort())
  })

  it('shares no tile between two scopes', () => {
    const allLabels = SCOPES.flatMap(scope => LABELS_BY_SCOPE[scope])

    expect(new Set(allLabels).size).toBe(allLabels.length)
  })

  it.each(SCOPES)('renders the %s scope as summary bands, with no icon card', scope => {
    const wrapper = mountGrid(scope)

    expect(wrapper.findAll('[role="group"]')).toHaveLength(BANDS_BY_SCOPE[scope])
    expect(wrapper.find('svg').exists()).toBe(false)
  })

  it('shows an absent figure as unknown, not as a dash or a zero', () => {
    const wrapper = mountGrid('operations')

    const cells = wrapper.findAll('[data-testid^="summary-band-cell-"]')
    expect(cells.length).toBeGreaterThan(0)
    cells.forEach(cell => expect(cell.attributes('data-unknown')).toBe('true'))
  })

  it('shows the figures it was given, zero included', () => {
    const operations = mountWithData('operations')
    const users = mountWithData('users')

    expect(valueOf(operations, kpi.invalidAuth)).toBe('3')
    expect(valueOf(operations, kpi.expired)).toBe('0')
    expect(valueOf(operations, kpi.queue)).toBe('7')
    expect(valueOf(operations, kpi.failed)).toBe('2')
    expect(valueOf(users, en.admin.users)).toBe('12')
  })
})
