const sources = import.meta.glob('../../src/**/*.vue', { query: '?raw', import: 'default', eager: true }) as Record<string, string>

const CONTENT_ZONES_WITH_SKELETONS = [
  'src/components/group-industry/ContractSaleSuggestions.vue',
  'src/components/group-industry/ContributionTable.vue',
  'src/components/group-industry/MemberTable.vue',
  'src/components/group-industry/ProjectTemplatesPanel.vue',
  'src/components/group-industry/SalesTable.vue',
  'src/components/group-industry/SaleSuggestionsPanel.vue',
  'src/components/group-industry/SellForecastCard.vue',
  'src/components/group-industry/new-project/NewProjectLineRentalOverride.vue',
  'src/views/GroupIndustry/GroupIndustryList.vue',
  'src/views/GroupIndustry/GroupIndustryJoin.vue',
  'src/components/industry/IndustryRevenueTab.vue',
  'src/components/industry/ProductionOpportunitiesCard.vue',
  'src/components/industry/SellMarketsCard.vue',
  'src/views/IndustryHangars.vue',
  'src/views/IndustrySkills.vue',
  'src/components/industry/ProfitMarginTab.vue',
  'src/components/industry/BuyVsBuildTab.vue',
  'src/components/industry/PivotAdvisorTab.vue',
  'src/components/industry/BatchScanTab.vue',
  'src/components/industry/StockpileDashboard.vue',
  'src/components/industry/BlueprintLibraryTab.vue',
]

const SMALL_SPINNER_SIZES = ['xs', 'xs+', 'sm']
const LARGE_RAW_SPINNER = /<svg[^>]*class="[^"]*\bw-(?:5|6|8|10|12|16)\b[^"]*\banimate-spin\b|<svg[^>]*class="[^"]*\banimate-spin\b[^"]*\bw-(?:5|6|8|10|12|16)\b/
const SKELETON_COMPONENT = /import Skeleton(?:Rows|Card|Kpi|Block) from '@\/components\/common\/Skeleton/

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

describe('Industry loading states', () => {
  describe.each(CONTENT_ZONES_WITH_SKELETONS)('%s', (path) => {
    it('shows a skeleton in the content zone instead of a large spinner', () => {
      const source = sourceOf(path)

      expect(source).toMatch(SKELETON_COMPONENT)
      expect(largeLoadingSpinners(source)).toEqual([])
      expect(source).not.toMatch(LARGE_RAW_SPINNER)
    })
  })

  it('keeps the spinner of the button that saves a sale', () => {
    expect(sourceOf('src/components/group-industry/SalesTable.vue')).toContain('<LoadingSpinner v-if="submittingSale" size="sm" />')
  })

  it('keeps the spinner of the refetch line of the margin analysis', () => {
    expect(sourceOf('src/components/industry/ProfitMarginTab.vue')).toContain('class="w-4 h-4 animate-spin text-cyan-500"')
  })
})
