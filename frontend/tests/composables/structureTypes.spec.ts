import type { StructureConfig } from '@/stores/industry'
import { formatRigName, hullsOf, isEngineeringComplexType, isRefineryType } from '@/composables/structureTypes'

function structureOfType(structureType: StructureConfig['structureType']): StructureConfig {
  return { structureType } as StructureConfig
}

describe('structure type helpers', () => {
  it.each([
    ['athanor', true],
    ['tatara', true],
    ['refinery', true],
    ['raitaru', false],
    ['station', false],
  ])('tells whether %s is a refinery: %s', (structureType, expected) => {
    expect(isRefineryType(structureType)).toBe(expected)
  })

  it.each([
    ['raitaru', true],
    ['azbel', true],
    ['sotiyo', true],
    ['engineering_complex', true],
    ['athanor', false],
    ['station', false],
  ])('tells whether %s is an engineering complex: %s', (structureType, expected) => {
    expect(isEngineeringComplexType(structureType)).toBe(expected)
  })

  it('lists the hulls a legacy structure type can become', () => {
    expect({
      engineeringComplex: hullsOf(structureOfType('engineering_complex')),
      refinery: hullsOf(structureOfType('refinery')),
      raitaru: hullsOf(structureOfType('raitaru')),
    }).toEqual({
      engineeringComplex: ['raitaru', 'azbel', 'sotiyo'],
      refinery: ['athanor', 'tatara'],
      raitaru: [],
    })
  })

  it('removes the Standup set prefix of a rig name', () => {
    expect([
      formatRigName('Standup M-Set Basic Small Ship Manufacturing Material Efficiency I'),
      formatRigName('Standup L-Set Thukker Reactor Efficiency I'),
      formatRigName('Standup XL-Set Capital Ship Manufacturing Efficiency I'),
      formatRigName('Unprefixed rig'),
    ]).toEqual([
      'Basic Small Ship Manufacturing Material Efficiency I',
      'Thukker Reactor Efficiency I',
      'Capital Ship Manufacturing Efficiency I',
      'Unprefixed rig',
    ])
  })
})
