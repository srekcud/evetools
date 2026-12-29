export const ALL_CATEGORIES = 'all'
export const FAVORITES_CATEGORY = 'favorites'
export const CONTRACTS_VENUE = 'contracts'
export const PAGE_SIZE = 50
export const DAYS_PER_MONTH = 30
export const PERCENT = 100

export const CATEGORY_OPTIONS = [
  { value: 'all', label: 'All' },
  { value: 't1_ships', label: 'T1 Ships' },
  { value: 't2_ships', label: 'T2 Ships' },
  { value: 't1_modules', label: 'T1 Modules' },
  { value: 't2_modules', label: 'T2 Modules' },
  { value: 'capitals', label: 'Capitals' },
  { value: 'components', label: 'Components' },
  { value: 'ammo_charges', label: 'Ammo & Charges' },
  { value: 'drones', label: 'Drones' },
  { value: 'rigs', label: 'Rigs' },
  { value: 'reactions', label: 'Reactions' },
]

export const SPECIFIC_CATEGORY_OPTIONS = CATEGORY_OPTIONS.filter(o => o.value !== ALL_CATEGORIES)

export const CATEGORY_LABEL_MAP: Record<string, string> = Object.fromEntries(
  CATEGORY_OPTIONS.map(o => [o.value, o.label]),
)

export const SELL_VENUE_OPTIONS = [
  { value: 'jita', label: 'Jita' },
  { value: 'structure', label: 'Structure' },
  { value: CONTRACTS_VENUE, label: 'Public Contracts' },
]
