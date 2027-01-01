import type { FleetDoctrine, FleetDoctrineSummary } from '@/stores/industry/doctrines'

export const RIFTER_WING_ID = 'doctrine-rifter-wing'
export const MERLIN_WING_ID = 'doctrine-merlin-wing'
export const FIT_A_ID = 'fit-a'
export const FIT_B_ID = 'fit-b'

export const RIFTER_WING_SUMMARY: FleetDoctrineSummary = {
  id: RIFTER_WING_ID,
  name: 'Rifter wing',
  fits: [
    { id: FIT_A_ID, name: 'Fit A', hullTypeId: 587, hullName: 'Rifter', countByVerdict: { can_fly: 1, unknown: 1, cannot_fly: 1 } },
    { id: FIT_B_ID, name: 'Fit B', hullTypeId: 587, hullName: 'Rifter', countByVerdict: { can_fly: 0, unknown: 3, cannot_fly: 0 } },
  ],
}

export const MERLIN_WING_SUMMARY: FleetDoctrineSummary = {
  id: MERLIN_WING_ID,
  name: 'Merlin wing',
  fits: [
    { id: 'fit-merlin', name: 'Merlin blaster', hullTypeId: 603, hullName: 'Merlin', countByVerdict: { can_fly: 1, unknown: 0, cannot_fly: 0 } },
  ],
}

export const RIFTER_WING: FleetDoctrine = {
  id: RIFTER_WING_ID,
  name: 'Rifter wing',
  fits: [
    {
      id: FIT_A_ID,
      name: 'Fit A',
      eft: '[Rifter, Fit A]\n200mm AutoCannon I, EMP S\nWarrior I x5',
      hullTypeId: 587,
      hullName: 'Rifter',
      entries: [
        { typeId: 484, typeName: '200mm AutoCannon I', kind: 'module' },
        { typeId: 185, typeName: 'EMP S', kind: 'charge' },
        { typeId: 2486, typeName: 'Warrior I', kind: 'drone' },
      ],
      unresolvedNames: [],
      requirements: [
        { skillId: 3330, skillName: 'Minmatar Frigate', level: 1 },
        { skillId: 3300, skillName: 'Gunnery', level: 3 },
        { skillId: 3436, skillName: 'Drones', level: 2 },
      ],
      pilots: [
        { characterId: 2_219_000_011, characterName: 'Aria Solberg', verdict: 'can_fly', gaps: [] },
        {
          characterId: 2_219_000_013,
          characterName: 'Cleo Vance',
          verdict: 'unknown',
          gaps: [
            { skillId: 3330, skillName: 'Minmatar Frigate', requiredLevel: 1, heldLevel: null },
            { skillId: 3300, skillName: 'Gunnery', requiredLevel: 3, heldLevel: null },
            { skillId: 3436, skillName: 'Drones', requiredLevel: 2, heldLevel: null },
          ],
        },
        {
          characterId: 2_219_000_012,
          characterName: 'Brann Holt',
          verdict: 'cannot_fly',
          gaps: [
            { skillId: 3300, skillName: 'Gunnery', requiredLevel: 3, heldLevel: 2 },
            { skillId: 3436, skillName: 'Drones', requiredLevel: 2, heldLevel: 0 },
          ],
        },
      ],
      countByVerdict: { can_fly: 1, unknown: 1, cannot_fly: 1 },
    },
    {
      id: FIT_B_ID,
      name: 'Fit B',
      eft: '[Rifter, Fit B]\nDamage Control II\nImaginary Module I',
      hullTypeId: 587,
      hullName: 'Rifter',
      entries: [{ typeId: 2048, typeName: 'Damage Control II', kind: 'module' }],
      unresolvedNames: ['Imaginary Module I'],
      requirements: [{ skillId: 3330, skillName: 'Minmatar Frigate', level: 1 }],
      pilots: [
        { characterId: 2_219_000_011, characterName: 'Aria Solberg', verdict: 'unknown', gaps: [] },
        { characterId: 2_219_000_012, characterName: 'Brann Holt', verdict: 'unknown', gaps: [] },
        {
          characterId: 2_219_000_013,
          characterName: 'Cleo Vance',
          verdict: 'unknown',
          gaps: [{ skillId: 3330, skillName: 'Minmatar Frigate', requiredLevel: 1, heldLevel: null }],
        },
      ],
      countByVerdict: { can_fly: 0, unknown: 3, cannot_fly: 0 },
    },
  ],
}

export const RIFTER_WING_AFTER_SKILLS_SYNC: FleetDoctrine = {
  ...RIFTER_WING,
  fits: [
    {
      ...RIFTER_WING.fits[0],
      pilots: [
        { characterId: 2_219_000_011, characterName: 'Aria Solberg', verdict: 'can_fly', gaps: [] },
        { characterId: 2_219_000_013, characterName: 'Cleo Vance', verdict: 'can_fly', gaps: [] },
        RIFTER_WING.fits[0].pilots[2],
      ],
      countByVerdict: { can_fly: 2, unknown: 0, cannot_fly: 1 },
    },
    {
      ...RIFTER_WING.fits[1],
      pilots: RIFTER_WING.fits[1].pilots.map(pilot => ({ ...pilot, gaps: [] })),
    },
  ],
}

export const MERLIN_WING: FleetDoctrine = {
  id: MERLIN_WING_ID,
  name: 'Merlin wing',
  fits: [
    {
      id: 'fit-merlin',
      name: 'Merlin blaster',
      eft: '[Merlin, Merlin blaster]\nLight Neutron Blaster I',
      hullTypeId: 603,
      hullName: 'Merlin',
      entries: [{ typeId: 3009, typeName: 'Light Neutron Blaster I', kind: 'module' }],
      unresolvedNames: [],
      requirements: [{ skillId: 3328, skillName: 'Gallente Frigate', level: 1 }],
      pilots: [{ characterId: 2_219_000_011, characterName: 'Aria Solberg', verdict: 'can_fly', gaps: [] }],
      countByVerdict: { can_fly: 1, unknown: 0, cannot_fly: 0 },
    },
  ],
}
