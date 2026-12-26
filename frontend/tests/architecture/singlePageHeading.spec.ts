const sources = import.meta.glob('../../src/**/*.vue', { query: '?raw', import: 'default', eager: true }) as Record<string, string>

const LEVEL_ONE_HEADING = /<h1\b/

const PAGES_OUTSIDE_THE_MAIN_LAYOUT = [
  'src/layouts/MainLayout.vue',
  'src/views/Login.vue',
  'src/views/Help.vue',
  'src/views/Legal.vue',
  'src/views/SharedShoppingList.vue',
  'src/components/group-industry/GroupCompanion.vue',
  'src/components/mining-site/MiningCompanionPanel.vue',
  'src/components/planetary/PiCompanion.vue',
]

function filesWithLevelOneHeading(): string[] {
  return Object.entries(sources)
    .filter(([, content]) => LEVEL_ONE_HEADING.test(content))
    .map(([file]) => file.replace('../../', ''))
    .sort()
}

describe('Page headings', () => {
  it('leaves the level one heading to the layout header, except in the pages and windows that render outside it', () => {
    expect(Object.keys(sources).length).toBeGreaterThan(100)
    expect(filesWithLevelOneHeading()).toEqual([...PAGES_OUTSIDE_THE_MAIN_LAYOUT].sort())
  })

  it('keeps a visible title on the views that showed one', () => {
    const viewsWithVisibleTitle = [
      'src/views/Contracts.vue',
      'src/views/Settings.vue',
      'src/views/Characters.vue',
      'src/views/MarketBrowser.vue',
      'src/views/PlanetaryInteraction.vue',
      'src/views/GroupIndustry/GroupIndustryList.vue',
      'src/views/MiningOperation/MiningOperationList.vue',
    ]
    const missingTitle = viewsWithVisibleTitle.filter(file => !/<h2\b/.test(sources[`../../${file}`] ?? ''))

    expect(missingTitle).toEqual([])
  })
})
