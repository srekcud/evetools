import type { FleetDoctrineCorporation } from '@/stores/industry/doctrineCorporation'

export const CORPORATION_DOCTRINE_ID = '018f0000-0000-7000-8000-000000002249'
export const CORPORATION_BOARD_PATH = `/industry/doctrines/${CORPORATION_DOCTRINE_ID}/corporation`
export const SETTINGS_PATH = '/me/settings'

const FIT_ID = '018f0000-0000-7000-8000-00000000a249'

export const BOARD: FleetDoctrineCorporation = {
  id: CORPORATION_DOCTRINE_ID,
  sharingEnabled: false,
  corporations: [
    {
      corporationId: 98_249_001,
      corporationName: 'Rifter Enthusiasts',
      fits: [
        {
          id: FIT_ID,
          name: 'Rifter AC',
          hullTypeId: 587,
          hullName: 'Rifter',
          countByVerdict: { can_fly: 1, unknown: 1, cannot_fly: 1 },
          pilots: [
            { characterId: 2_249_000_001, characterName: 'Able Pilot', verdict: 'can_fly', missingSkills: [] },
            { characterId: 2_249_000_002, characterName: 'Fresh Pilot', verdict: 'unknown', missingSkills: [] },
            {
              characterId: 2_249_000_003,
              characterName: 'Green Pilot',
              verdict: 'cannot_fly',
              missingSkills: [
                { skillId: 3300, skillName: 'Gunnery', requiredLevel: 3 },
                { skillId: 9_900_001, skillName: null, requiredLevel: 2 },
              ],
            },
          ],
        },
      ],
    },
  ],
}

export const BOARD_SHARING: FleetDoctrineCorporation = { ...BOARD, sharingEnabled: true }

export const BOARD_NOBODY_SHARES: FleetDoctrineCorporation = {
  ...BOARD,
  corporations: [
    {
      ...BOARD.corporations[0],
      fits: [{ ...BOARD.corporations[0].fits[0], pilots: [], countByVerdict: { can_fly: 0, unknown: 0, cannot_fly: 0 } }],
    },
  ],
}

export const BOARD_WITHOUT_CORPORATION: FleetDoctrineCorporation = { ...BOARD, corporations: [] }
