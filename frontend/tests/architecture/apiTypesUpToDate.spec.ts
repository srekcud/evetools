import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { generateApiTypes, GENERATED_TYPES_PATH } from '../../scripts/apiTypes.mjs'

const GENERATION_TIMEOUT_MS = 120_000
const REGENERATE_COMMAND = 'npm --prefix frontend run types:generate'

describe('generated API types', () => {
  it(
    'match the OpenAPI snapshot they are generated from',
    async () => {
      const generated = await generateApiTypes()
      const committed = readFileSync(GENERATED_TYPES_PATH, 'utf8')

      expect(
        generated === committed,
        `src/types/api.generated.ts is stale, run: ${REGENERATE_COMMAND}`,
      ).toBe(true)
    },
    GENERATION_TIMEOUT_MS,
  )

  it('are the source of the PVE expense and loot sale shapes', () => {
    const pveTypes = readFileSync(resolve(__dirname, '../../src/types/pve.ts'), 'utf8')

    expect(pveTypes).toContain("components['schemas']['PveExpense']")
    expect(pveTypes).toContain("components['schemas']['PveLootSale']")
  })

  it('are the source of the Intel map, route, bridge, system stat, solar system and pilot shapes', () => {
    const intelTypes = readFileSync(resolve(__dirname, '../../src/types/intel.ts'), 'utf8')
    const pilotTypes = readFileSync(resolve(__dirname, '../../src/intel/pilotRows.ts'), 'utf8')

    for (const schema of ['IntelMap', 'IntelRoute', 'IntelSystemStats', 'IntelBridge', 'IntelSolarSystem']) {
      expect(intelTypes).toContain(`components['schemas']['${schema}']`)
    }
    expect(pilotTypes).toContain("components['schemas']['IntelPilotResolution']")
  })

  it('are the source of the Industry profit margin, batch scan, buy vs build, pivot advisor and stockpile shapes', () => {
    const industryTypes = readFileSync(resolve(__dirname, '../../src/stores/industry/types.ts'), 'utf8')

    for (const schema of ['IndustryProfitMargin', 'IndustryBatchScan', 'IndustryBuyVsBuild', 'IndustryPivotAdvisor', 'StockpileStatus', 'StockpileImportPreview']) {
      expect(industryTypes).toContain(`Schemas['${schema}']`)
    }
  })
})
