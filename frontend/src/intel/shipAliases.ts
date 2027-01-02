export const SHIP_ALIASES: Readonly<Record<string, string>> = {
  inty: 'Interceptor',
  ceptor: 'Interceptor',
  dic: 'Interdictor',
  hic: 'Heavy Interdiction Cruiser',
  recon: 'Recon Ship',
  blops: 'Black Ops',
  bomber: 'Stealth Bomber',
  covops: 'Covert Ops',
  hac: 'Heavy Assault Cruiser',
  logi: 'Logistics',
  fax: 'Force Auxiliary',
  dread: 'Dreadnought',
  t3c: 'Strategic Cruiser',
  t3d: 'Tactical Destroyer',
  bc: 'Battlecruiser',
  bs: 'Battleship',
  frig: 'Frigate',
  dessie: 'Destroyer',
  vni: 'Vexor Navy Issue',
  scimi: 'Scimitar',
  basi: 'Basilisk',
}

const PLURAL_SUFFIX = 's'
const MEANING_BY_ALIAS: ReadonlyMap<string, string> = new Map(Object.entries(SHIP_ALIASES))

function aliasMeaning(word: string): string | null {
  return MEANING_BY_ALIAS.get(word) ?? null
}

export function shipAliasLabel(word: string): string | null {
  const lowerCased = word.toLowerCase()
  const singular = lowerCased.endsWith(PLURAL_SUFFIX) ? lowerCased.slice(0, -PLURAL_SUFFIX.length) : lowerCased
  const meaning = aliasMeaning(lowerCased) ?? aliasMeaning(singular)
  return meaning === null ? null : `${word} (${meaning})`
}
