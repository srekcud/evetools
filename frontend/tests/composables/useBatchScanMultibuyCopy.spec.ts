import { computed } from 'vue'
import { useBatchScanMultibuyCopy } from '@/composables/useBatchScanMultibuyCopy'
import { batchScanItem } from './batchScanFixtures'

function stubClipboard(writeText: (text: string) => Promise<void>) {
  const spy = vi.fn(writeText)
  Object.defineProperty(navigator, 'clipboard', { value: { writeText: spy }, configurable: true })
  return spy
}

afterEach(() => {
  vi.useRealTimers()
})

describe('useBatchScanMultibuyCopy', () => {
  it('copies one multibuy line per profitable named item, then clears the copied flag', async () => {
    vi.useFakeTimers()
    const writeText = stubClipboard(async () => undefined)
    const items = [
      batchScanItem({ typeId: 1, typeName: 'Rifter', marginPercent: 12 }),
      batchScanItem({ typeId: 2, typeName: 'Losing', marginPercent: -1 }),
      batchScanItem({ typeId: 3, typeName: null, marginPercent: 30 }),
    ]
    const { copied, copyToMultibuy } = useBatchScanMultibuyCopy(computed(() => items))

    await copyToMultibuy()
    const flagRightAfter = copied.value
    vi.advanceTimersByTime(2000)

    expect({ written: writeText.mock.calls, flagRightAfter, flagLater: copied.value }).toEqual({
      written: [['Rifter\t1']],
      flagRightAfter: true,
      flagLater: false,
    })
  })

  it('leaves the copied flag down when the clipboard refuses the write', async () => {
    stubClipboard(async () => { throw new Error('denied') })
    const { copied, copyToMultibuy } = useBatchScanMultibuyCopy(computed(() => [batchScanItem()]))

    await copyToMultibuy()

    expect(copied.value).toBe(false)
  })
})
