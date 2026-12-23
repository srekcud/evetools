import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

const SOURCE_ROOT = resolve(__dirname, '../../src')

const WITH_FRESHNESS: readonly (readonly [string, string])[] = [
  ['views/PlanetaryInteraction.vue', 'pi-colonies'],
  ['components/ledger/MiningTab.vue', 'mining'],
  ['components/ledger/PveTab.vue', 'pve'],
  ['views/Assets.vue', 'assets'],
]
const WITHOUT_FRESHNESS = ['components/assets/ContractsTab.vue'] as const
const ALL_HEADERS = [...WITH_FRESHNESS.map(([file]) => file), ...WITHOUT_FRESHNESS]

function source(file: string): string {
  return readFileSync(resolve(SOURCE_ROOT, file), 'utf8')
}

describe('module headers', () => {
  it.each(ALL_HEADERS)('%s synchronises through the shared SyncButton', (file) => {
    const content = source(file)

    expect(content).toContain('<SyncButton')
    expect(content).toContain("@/components/common/SyncButton.vue")
  })

  it.each(ALL_HEADERS)('%s no longer labels its header button Refresh', (file) => {
    expect(source(file)).not.toMatch(/t\('common\.actions\.refresh'\)/)
  })

  it.each(WITH_FRESHNESS)('%s shows freshness through DataFreshness with its own source', (file, dataSource) => {
    const content = source(file)

    expect(content).toContain('<DataFreshness')
    expect(content).toContain(`source="${dataSource}"`)
  })

  it.each(ALL_HEADERS)('%s has a header bar that wraps with a gap', (file) => {
    expect(source(file)).toMatch(/class="flex flex-wrap items-center (?:justify-between|justify-end) gap-3/)
  })

  it('wraps the PVE header button group as well', () => {
    expect(source('components/ledger/PveTab.vue')).toMatch(/class="flex flex-wrap items-center gap-3"/)
  })

  it('keeps one primary action in the PVE toolbar: Add expense', () => {
    const content = source('components/ledger/PveTab.vue')
    const header = content.slice(content.indexOf('<!-- Header -->'), content.indexOf('<!-- Error -->'))

    expect(header.match(/btn-primary/g)).toHaveLength(1)
    expect(header).toMatch(/btn-primary[^>]*>[\s\S]*?pve\.addExpense/)
    expect(header).not.toContain('btn-success')
    expect(header).not.toContain('bg-purple-600')
  })

  it('turns the PVE ammo button into a labelled settings icon button', () => {
    const content = source('components/ledger/PveTab.vue')
    const header = content.slice(content.indexOf('<!-- Header -->'), content.indexOf('<!-- Error -->'))

    expect(header).toMatch(/:aria-label="t\('pve\.configAmmo'\)"/)
    expect(header).not.toContain("t('pve.expenseTypes.ammo')")
  })
})
