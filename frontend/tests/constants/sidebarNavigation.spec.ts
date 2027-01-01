import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import * as sidebarNavigation from '@/constants/sidebarNavigation'
import { adminNavItem, allNavEntries, isModuleHidden, isNavItemActive, moduleIdsToUnhide, pageOfPath, settableModules } from '@/constants/sidebarNavigation'
import { present } from '../present'

interface PageEntry {
  route: string
  labelKey: string
}

function pagesOf(module: object): PageEntry[] {
  const { pages } = module as { pages?: PageEntry[] }
  return pages ?? []
}

function messageAt(messages: unknown, key: string): unknown {
  return key.split('.').reduce<unknown>((node, part) => (typeof node === 'object' && node !== null ? (node as Record<string, unknown>)[part] : undefined), messages)
}

describe('sidebar navigation registry', () => {
  it('declares the nine modules in order with their route and their pages, and no collapsible group', () => {
    expect(allNavEntries.map(module => [module.id, module.route, pagesOf(module).map(page => page.route)])).toEqual([
      ['dashboard', '/dashboard', []],
      ['industry', '/industry', ['/industry', '/industry/todo', '/industry/projects', '/industry/analysis', '/industry/production', '/industry/factory', '/industry/revenue', '/industry/skills', '/industry/hangars']],
      ['mining', '/mining/operations', ['/mining/operations', '/mining/moons', '/mining/structures', '/mining/sites', '/mining/ore-value', '/mining/my-mining']],
      ['pve', '/pve/revenue', ['/pve/revenue', '/pve/escalations']],
      ['intel', '/intel', ['/intel', '/intel/pilots', '/intel/bridges', '/intel/sources']],
      ['planetary', '/planetary', []],
      ['commerce', '/market', ['/market', '/appraisal', '/contracts']],
      ['patrimoine', '/balance', ['/balance', '/assets']],
      ['account', '/characters', ['/characters', '/settings']],
    ])
    expect(allNavEntries.filter(module => ['dashboard', 'planetary', 'patrimoine'].includes(module.id)).map(module => module.labelKey)).toEqual([
      'nav.dashboard',
      'nav.planetary',
      'nav.patrimoine',
    ])
    expect('isNavGroup' in sidebarNavigation).toBe(false)
    expect(adminNavItem.route).toBe('/admin')
  })

  it('labels every module and page with a key translated in English and in French', () => {
    const labelKeys = allNavEntries.flatMap(module => [module.labelKey, ...pagesOf(module).map(page => page.labelKey)])

    const untranslated = labelKeys.filter(key => [en, fr].some(messages => typeof messageAt(messages, key) !== 'string' || messageAt(messages, key) === ''))

    expect(untranslated).toEqual([])
    expect(messageAt(en, 'nav.dashboard')).toBe('Home')
    expect(messageAt(en, 'nav.planetary')).toBe('Planetary')
    expect(messageAt(en, 'nav.patrimoine')).toBe('Wealth')
    expect(messageAt(fr, 'nav.dashboard')).toBe('Accueil')
    expect(messageAt(fr, 'nav.planetary')).toBe('Planétaire')
    expect(messageAt(fr, 'nav.patrimoine')).toBe('Patrimoine')
  })

  it('activates a module on its pages and on its path prefixes, including details and invitations', () => {
    expect(allNavEntries.map(module => module.id)).toHaveLength(9)
    const moduleOf = (id: string) => present(allNavEntries.find(module => module.id === id))

    expect([
      isNavItemActive(moduleOf('mining'), '/mining/sites/6c1d90a4'),
      isNavItemActive(moduleOf('mining'), '/mining-operations'),
      isNavItemActive(moduleOf('mining'), '/mining-sites'),
      isNavItemActive(moduleOf('industry'), '/industry/join/AB12CD'),
      isNavItemActive(moduleOf('industry'), '/join/AB12CD'),
      isNavItemActive(moduleOf('pve'), '/pve/escalations'),
      isNavItemActive(moduleOf('intel'), '/intel/pilots'),
      isNavItemActive(moduleOf('account'), '/settings/mining'),
      isNavItemActive(moduleOf('commerce'), '/contracts'),
      isNavItemActive(moduleOf('patrimoine'), '/assets'),
      isNavItemActive(moduleOf('dashboard'), '/assets'),
    ]).toEqual([true, true, true, true, true, true, true, true, true, true, false])
  })

  it('lets the user hide the eight modules except Account, which carries the settings', () => {
    expect(settableModules.map(module => module.id)).toEqual(['dashboard', 'industry', 'mining', 'pve', 'intel', 'planetary', 'commerce', 'patrimoine'])
  })

  it('reads the legacy page ids of the former economy group as the hidden state of Commerce and Wealth', () => {
    expect([
      isModuleHidden(['commerce'], 'commerce'),
      isModuleHidden(['market', 'appraisal'], 'commerce'),
      isModuleHidden(['market'], 'commerce'),
      isModuleHidden(['appraisal'], 'commerce'),
      isModuleHidden(['patrimoine'], 'patrimoine'),
      isModuleHidden(['ledger', 'assets'], 'patrimoine'),
      isModuleHidden(['ledger'], 'patrimoine'),
      isModuleHidden(['account'], 'account'),
    ]).toEqual([true, true, false, false, true, true, false, false])
    expect(moduleIdsToUnhide('commerce')).toEqual(['commerce', 'market', 'appraisal'])
    expect(moduleIdsToUnhide('patrimoine')).toEqual(['patrimoine', 'ledger', 'assets'])
    expect(moduleIdsToUnhide('mining')).toEqual(['mining', 'mining-operations'])
  })

  it.each([
    ['the to do page', '/industry/todo', 'industryModule.tabs.todo'],
    ['the factory page', '/industry/factory', 'industryModule.tabs.factory'],
    ['the skills page', '/industry/skills', 'industry.workshop.skillsLink'],
    ['the corporation hangars page', '/industry/hangars', 'industry.workshop.header.hangars'],
    ['a project page', '/industry/projects/6c1d90a4', 'industryModule.tabs.projects'],
  ])('finds the industry page of %s for the breadcrumb', (_case, path, labelKey) => {
    const industry = present(allNavEntries.find(module => module.id === 'industry'))

    expect(pageOfPath(industry, path)?.labelKey).toBe(labelKey)
  })

  it('flags the skills and hangars pages as secondary and every other industry page as a tab with an id', () => {
    const industry = present(allNavEntries.find(module => module.id === 'industry'))

    expect(industry.pages.map(page => [page.route, page.secondary === true, page.id ?? null])).toEqual([
      ['/industry', false, 'workshop'],
      ['/industry/todo', false, 'todo'],
      ['/industry/projects', false, 'projects'],
      ['/industry/analysis', false, 'analysis'],
      ['/industry/production', false, 'production'],
      ['/industry/factory', false, 'factory'],
      ['/industry/revenue', false, 'revenue'],
      ['/industry/skills', true, null],
      ['/industry/hangars', true, null],
    ])
  })
})
