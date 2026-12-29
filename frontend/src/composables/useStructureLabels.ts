import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useFormatters } from '@/composables/useFormatters'

const CATEGORY_LABEL_KEYS = [
  'basic_small_ship',
  'basic_medium_ship',
  'basic_large_ship',
  'advanced_small_ship',
  'advanced_medium_ship',
  'advanced_large_ship',
  'capital_ship',
  'basic_capital_component',
  'advanced_component',
  'structure_component',
  'equipment',
  'ammunition',
  'drone',
  'fighter',
  'structure',
  'composite_reaction',
  'biochemical_reaction',
  'hybrid_reaction',
  'research',
] as const

export function useStructureLabels() {
  const { t } = useI18n()
  const { formatNumber } = useFormatters()

  const structureTypeLabels = computed<Record<string, string>>(() => ({
    station: t('industry.structures.npcStationOption'),
    raitaru: t('industry.structures.typeLabel.raitaru'),
    azbel: t('industry.structures.typeLabel.azbel'),
    sotiyo: t('industry.structures.typeLabel.sotiyo'),
    athanor: t('industry.structures.typeLabel.athanor'),
    tatara: t('industry.structures.typeLabel.tatara'),
    // Legacy support
    engineering_complex: t('industry.structures.typeLabel.engineeringComplexLegacy'),
    refinery: t('industry.structures.typeLabel.refineryLegacy'),
  }))

  const categoryLabels = computed<Record<string, string>>(() => Object.fromEntries(
    CATEGORY_LABEL_KEYS.map(category => [category, t(`industry.structures.categories.${category}`)]),
  ))

  function formatFacilityTaxRate(rate: number): string {
    return t('industry.structures.facilityTaxValue', { rate: formatNumber(rate) })
  }

  function formatTargetCategories(categories: string[]): string {
    if (!categories || categories.length === 0) return ''
    return categories.map(c => categoryLabels.value[c] || c).join(', ')
  }

  function formatCategoryBonuses(categoryBonuses: Record<string, number>): string {
    return Object.entries(categoryBonuses)
      .map(([category, bonus]) => `${categoryLabels.value[category] || category}: -${bonus}%`)
      .join(', ')
  }

  return { structureTypeLabels, formatFacilityTaxRate, formatTargetCategories, formatCategoryBonuses }
}
