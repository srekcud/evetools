import { normalizeSearchText } from '@/utils/commandPaletteSearch'
import type { BlueprintLibrary, BlueprintLibraryEntry } from '@/stores/industry/types'

export const BLUEPRINT_PAGE_SIZE = 100

export function libraryOf(
  blueprints: BlueprintLibraryEntry[],
  overrides: Partial<BlueprintLibrary> = {},
): BlueprintLibrary {
  const countByKind = { bpo: 0, bpc: 0, bpr: 0 }
  for (const entry of blueprints) countByKind[entry.kind] += entry.count
  return {
    corporationState: 'known',
    blueprints,
    total: blueprints.length,
    page: 1,
    pageCount: 1,
    pageSize: BLUEPRINT_PAGE_SIZE,
    countByKind,
    ...overrides,
  }
}

export class ServedLibrary {
  constructor(
    readonly corporationState: BlueprintLibrary['corporationState'],
    readonly entries: BlueprintLibraryEntry[],
  ) {}

  answer(endpoint: string): BlueprintLibrary {
    const query = new URL(endpoint, 'http://localhost').searchParams
    const scope = query.get('scope')
    const kinds = query.getAll('kind[]')
    const search = normalizeSearchText(query.get('q') ?? '')
    const productTypeIds = query.getAll('productTypeId[]').map(Number)
    const inUseOnly = query.get('usedByRunningJob') === '1'

    const matching = this.entries.filter(entry =>
      (scope === null || entry.scope === scope)
      && (!inUseOnly || entry.usedByRunningJob)
      && (productTypeIds.length === 0 || (entry.productTypeId !== null && productTypeIds.includes(entry.productTypeId)))
      && (search === '' || normalizeSearchText(entry.name).includes(search)),
    )
    const countByKind = { bpo: 0, bpc: 0, bpr: 0 }
    for (const entry of matching) countByKind[entry.kind] += entry.count

    const ofKinds = kinds.length === 0 ? matching : matching.filter(entry => kinds.includes(entry.kind))
    const pageCount = Math.max(1, Math.ceil(ofKinds.length / BLUEPRINT_PAGE_SIZE))
    const page = Math.min(Math.max(1, Number(query.get('page') ?? 1)), pageCount)
    return {
      corporationState: this.corporationState,
      blueprints: ofKinds.slice((page - 1) * BLUEPRINT_PAGE_SIZE, page * BLUEPRINT_PAGE_SIZE),
      total: ofKinds.length,
      page,
      pageCount,
      pageSize: BLUEPRINT_PAGE_SIZE,
      countByKind,
    }
  }
}

export function servedLibraryOf(
  corporationState: BlueprintLibrary['corporationState'],
  entries: BlueprintLibraryEntry[],
): ServedLibrary {
  return new ServedLibrary(corporationState, entries)
}
