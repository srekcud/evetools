import { computed } from 'vue'
import { flushPromises } from '@vue/test-utils'
import { apiRequest } from '@/services/api'
import { useBatchScanDiagnosis } from '@/composables/useBatchScanDiagnosis'
import { useScannerStore } from '@/stores/industry/scanner'
import { useStructuresStore } from '@/stores/industry/structures'
import { batchScanItem } from './batchScanFixtures'
import { mountComposable } from './mountComposable'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const STRUCTURE_ID = '1000000000001'

function mountDiagnosis(filtersChanged = false) {
  return mountComposable(() => useBatchScanDiagnosis(computed(() => filtersChanged))).result
}

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
})

describe('useBatchScanDiagnosis', () => {
  it('gives no line before the diagnosis rows are known', () => {
    const { scanDiagnosisLines } = mountDiagnosis()

    expect(scanDiagnosisLines.value).toEqual([])
  })

  it('gives no line while the filters differ from the last scan', () => {
    const { scanDiagnosisLines } = mountDiagnosis(true)
    useScannerStore().scanDiagnosisFailed = true

    expect(scanDiagnosisLines.value).toEqual([])
  })

  it('gives one plain line when the diagnosis request failed', () => {
    const { scanDiagnosisLines } = mountDiagnosis()
    useScannerStore().scanDiagnosisFailed = true

    expect(scanDiagnosisLines.value.map(line => line.linksToIndustrySettings)).toEqual([false])
  })

  it('gives a scanned line and a line per missing price when some rows have no sale price', () => {
    const { scanDiagnosisLines } = mountDiagnosis()
    useScannerStore().scanDiagnosisRows = [batchScanItem({ sellPrice: null, marginPercent: null, unknownReason: 'missing_sale_price' })]

    expect(scanDiagnosisLines.value).toHaveLength(2)
  })

  it('links the facility tax line to the industry settings and fetches the structures to name it', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ structures: [{ id: STRUCTURE_ID, name: 'Raitaru' }] })
    const { scanDiagnosisLines } = mountDiagnosis()
    useScannerStore().scanDiagnosisRows = [batchScanItem({ marginPercent: null, unknownReason: 'missing_facility_tax', unknownReasonStructureId: STRUCTURE_ID })]
    await flushPromises()

    const linkedLines = scanDiagnosisLines.value.filter(line => line.linksToIndustrySettings)

    expect({ names: useStructuresStore().structures.map(structure => structure.name), linkedCount: linkedLines.length, text: linkedLines[0]?.text.includes('Raitaru') }).toEqual({
      names: ['Raitaru'],
      linkedCount: 1,
      text: true,
    })
  })
})
