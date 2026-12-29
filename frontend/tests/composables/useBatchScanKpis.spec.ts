import { computed } from 'vue'
import { useBatchScanKpis } from '@/composables/useBatchScanKpis'
import { batchScanItem } from './batchScanFixtures'

describe('useBatchScanKpis', () => {
  it('counts the profitable items, their share and the best margin and ISK per day', () => {
    const items = [
      batchScanItem({ typeId: 1, marginPercent: 30, iskPerDay: 500 }),
      batchScanItem({ typeId: 2, marginPercent: -5, iskPerDay: 900 }),
      batchScanItem({ typeId: 3, marginPercent: null, iskPerDay: null }),
      batchScanItem({ typeId: 4, marginPercent: 10, iskPerDay: 100 }),
    ]

    const kpis = useBatchScanKpis(computed(() => items))

    expect({
      profitable: kpis.profitableCount.value,
      percent: kpis.profitablePercent.value,
      bestMargin: kpis.bestMarginItem.value?.item.typeId,
      bestIskDay: kpis.bestIskDayItem.value?.item.typeId,
    }).toEqual({ profitable: 2, percent: 50, bestMargin: 1, bestIskDay: 2 })
  })

  it('reports zero and no best item on an empty list', () => {
    const kpis = useBatchScanKpis(computed(() => []))

    expect({ percent: kpis.profitablePercent.value, bestMargin: kpis.bestMarginItem.value, bestIskDay: kpis.bestIskDayItem.value }).toEqual({ percent: 0, bestMargin: null, bestIskDay: null })
  })
})
