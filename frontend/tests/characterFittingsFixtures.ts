export type CharacterFittingsStatusFixture =
  | 'read'
  | 'missing_token'
  | 'authentication_required'
  | 'missing_scope'
  | 'esi_rate_limited'
  | 'esi_unavailable'
  | 'esi_error'

export interface GameFittingFixture {
  fittingId: number
  name: string
  hullTypeId: number
  hullName: string
  itemCount: number
  eft: string
}

export interface CharacterFittingsFixture {
  characterId: number
  characterName: string
  status: CharacterFittingsStatusFixture
  fittings: GameFittingFixture[]
}

export const RIFTER_BRAWL_EFT = '[Rifter, Rifter brawl]\nDamage Control II\n\n200mm AutoCannon I, EMP S\n\nWarrior I x5\n\nNanite Repair Paste x100'
export const MERLIN_BLASTER_EFT = '[Merlin, Merlin blaster]\nLight Neutron Blaster I, Antimatter Charge S\n\nHobgoblin I x2'
export const CRUCIFIER_TACKLE_EFT = '[Crucifier, Crucifier tackle]\nStasis Webifier I'

export const ARIA_FITTINGS: CharacterFittingsFixture = {
  characterId: 2_219_000_041,
  characterName: 'Aria Solberg',
  status: 'read',
  fittings: [
    { fittingId: 7_219_601, name: 'Rifter brawl', hullTypeId: 587, hullName: 'Rifter', itemCount: 5, eft: RIFTER_BRAWL_EFT },
    { fittingId: 7_219_603, name: 'Merlin blaster', hullTypeId: 603, hullName: 'Merlin', itemCount: 3, eft: MERLIN_BLASTER_EFT },
  ],
}

export const BRANN_FITTINGS: CharacterFittingsFixture = {
  characterId: 2_219_000_042,
  characterName: 'Brann Holt',
  status: 'read',
  fittings: [
    { fittingId: 7_219_701, name: 'Crucifier tackle', hullTypeId: 2161, hullName: 'Crucifier', itemCount: 1, eft: CRUCIFIER_TACKLE_EFT },
  ],
}

export const CLEO_WITHOUT_FITTING: CharacterFittingsFixture = {
  characterId: 2_219_000_043,
  characterName: 'Cleo Vance',
  status: 'read',
  fittings: [],
}

export function unreadableCharacter(status: CharacterFittingsStatusFixture): CharacterFittingsFixture {
  return { characterId: 2_219_000_044, characterName: 'Dora Lind', status, fittings: [] }
}
