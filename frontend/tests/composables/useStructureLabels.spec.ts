import en from '@/i18n/locales/en.json'
import { useStructureLabels } from '@/composables/useStructureLabels'
import { mountComposable } from './mountComposable'

describe('useStructureLabels', () => {
  it('names the structure types, legacy ones included', () => {
    const { result } = mountComposable(useStructureLabels)

    expect(result.structureTypeLabels.value).toMatchObject({
      station: en.industry.structures.npcStationOption,
      raitaru: en.industry.structures.typeLabel.raitaru,
      refinery: en.industry.structures.typeLabel.refineryLegacy,
    })
  })

  it('translates target categories and keeps an unknown one as is', () => {
    const { result } = mountComposable(useStructureLabels)

    expect({
      known: result.formatTargetCategories(['drone', 'fighter']),
      unknown: result.formatTargetCategories(['mystery']),
      none: result.formatTargetCategories([]),
    }).toEqual({
      known: `${en.industry.structures.categories.drone}, ${en.industry.structures.categories.fighter}`,
      unknown: 'mystery',
      none: '',
    })
  })

  it('lists the category bonuses as reductions', () => {
    const { result } = mountComposable(useStructureLabels)

    expect(result.formatCategoryBonuses({ drone: 2.4, mystery: 1 }))
      .toBe(`${en.industry.structures.categories.drone}: -2.4%, mystery: -1%`)
  })

  it('formats a facility tax rate', () => {
    const { result } = mountComposable(useStructureLabels)

    expect(result.formatFacilityTaxRate(0.25)).toContain('0.25')
  })
})
