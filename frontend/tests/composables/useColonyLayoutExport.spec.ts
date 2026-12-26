import { describe, expect, it } from 'vitest'
import { exportedColonyTemplate } from '@/composables/useColonyLayoutExport'

const nativeTemplates = import.meta.glob('../fixtures/gameTemplates/*.json', { query: '?raw', import: 'default', eager: true }) as Record<string, string>

const GENERATED_TEMPLATE = {
  Pln: 2016,
  R: [{ T: 3645, Q: 40, P: [2, 1] }],
  P: [
    { T: 2544, S: null, La: 1, Lo: -1, H: 0 },
    { T: 2474, S: 9832, La: 1.5, Lo: 1.57097, H: 0 },
  ],
  L: [{ S: 1, D: 2, Lv: 0 }],
  Diam: 12220,
  CmdCtrLv: 5,
}

describe('exportedColonyTemplate', () => {
  it('ships the native fixtures', () => {
    expect(Object.keys(nativeTemplates).length).toBeGreaterThanOrEqual(3)
  })

  it.each(Object.entries(nativeTemplates))('re-exports %s byte for byte as the game wrote it', (_path, native) => {
    const apiTemplate = JSON.parse(native) as Record<string, unknown>
    const storedName = String(apiTemplate.Cmt).trim()

    expect(exportedColonyTemplate(storedName, apiTemplate)).toBe(native)
  })

  it('writes a generated template with sorted keys, the game separators and a decimal point on float fields', () => {
    const exported = exportedColonyTemplate('Sample generated', GENERATED_TEMPLATE)

    expect(exported).toBe(
      '{"CmdCtrLv": 5, "Cmt": "Sample generated", "Diam": 12220.0, "L": [{"D": 2, "Lv": 0, "S": 1}], '
      + '"P": [{"H": 0, "La": 1.0, "Lo": -1.0, "S": null, "T": 2544}, {"H": 0, "La": 1.5, "Lo": 1.57097, "S": 9832, "T": 2474}], '
      + '"Pln": 2016, "R": [{"P": [2, 1], "Q": 40, "T": 3645}]}',
    )
  })

  it('keeps a fractional diameter as written', () => {
    const exported = exportedColonyTemplate('Sample generated', { ...GENERATED_TEMPLATE, Diam: 0.5 })

    expect(exported).toContain('"Diam": 0.5, ')
  })

  it('writes the library name as the comment when the layout was renamed', () => {
    const native = Object.values(nativeTemplates)[0]

    const exported = JSON.parse(exportedColonyTemplate('Renamed layout', JSON.parse(native))) as Record<string, unknown>

    expect(exported.Cmt).toBe('Renamed layout')
  })

  it('escapes non-ASCII characters of the name like the game does', () => {
    const exported = exportedColonyTemplate('Coolant · P2', GENERATED_TEMPLATE)

    expect(exported).toContain('"Cmt": "Coolant \\u00b7 P2"')
  })

  it('does not turn integer fields into floats', () => {
    const exported = exportedColonyTemplate('Sample generated', GENERATED_TEMPLATE)

    expect(exported).not.toMatch(/"(CmdCtrLv|H|Lv|Pln|Q|S|T|D)": -?\d+\.0\b/)
  })
})
