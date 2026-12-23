import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'

type Messages = Record<string, unknown>

function at(messages: Messages, key: string): unknown {
  return key.split('.').reduce<unknown>((node, part) => (typeof node === 'object' && node !== null ? (node as Messages)[part] : undefined), messages)
}

const PROJECT_SECTION_ORIGINS = ['research', 'jobs', 'reservation', 'structure']

describe('industry navigation names', () => {
  it.each([
    ['en', en, 'Chain and jobs'],
    ['fr', fr, 'Chaîne et jobs'],
  ] as const)('names the project section after its content in %s, apart from the Production module tab', (_locale, messages, sectionName) => {
    expect(at(messages, 'groupIndustry.tabs.chain')).toBe(sectionName)
    expect(at(messages, 'industryModule.tabs.production')).toBe('Production')
    const origins = PROJECT_SECTION_ORIGINS.map(origin => at(messages, `groupIndustry.flow.detail.origins.${origin}`))
    expect(origins.every(origin => typeof origin === 'string' && origin.startsWith(`${sectionName} › `))).toBe(true)
  })

  it.each([
    ['en', en, { batch: 'Profitability scan', buyVsBuild: 'Buy or build', pivot: 'Repurposing' }],
    ['fr', fr, { batch: 'Scan de rentabilité', buyVsBuild: 'Acheter ou fabriquer', pivot: 'Reconversion' }],
  ] as const)('spells out the analysis sub-tabs in %s', (_locale, messages, labels) => {
    expect([at(messages, 'industry.tabs.batch'), at(messages, 'industry.tabs.buyVsBuild'), at(messages, 'industry.tabs.pivot')])
      .toEqual([labels.batch, labels.buyVsBuild, labels.pivot])
  })

  it.each([
    ['en', en],
    ['fr', fr],
  ] as const)('uses one name for buy or build across the module in %s', (_locale, messages) => {
    const names = [
      'industry.tabs.buyVsBuild',
      'groupIndustry.flow.detail.titles.buyOrBuild',
      'industry.bridges.buyVsBuild',
      'industry.scanner.buyVsBuild.title',
    ].map(key => at(messages, key))

    expect(new Set(names).size).toBe(1)
  })

  it.each([
    ['en', en],
    ['fr', fr],
  ] as const)('has no subtitle shared by the workshop, analysis and production pages in %s', (_locale, messages) => {
    expect(at(messages, 'industry.subtitle')).toBeUndefined()
  })
})
