import { defineStore } from 'pinia'
import { ref } from 'vue'
import { apiRequest } from '@/services/api'
import type { ProfitMarginRelic } from '@/stores/industry/types'

type ProductRelics = {
  typeId: number
  relics: ProfitMarginRelic[]
}

export const useProductRelicsStore = defineStore('product-relics', () => {
  const relicsByProductTypeId = ref<Record<number, ProfitMarginRelic[]>>({})
  const error = ref<string | null>(null)
  const requestedProductTypeIds = new Set<number>()

  async function fetchRelics(productTypeId: number): Promise<void> {
    if (requestedProductTypeIds.has(productTypeId)) return
    requestedProductTypeIds.add(productTypeId)
    error.value = null
    try {
      const product = await apiRequest<ProductRelics>(`/industry/products/${productTypeId}/relics`)
      relicsByProductTypeId.value = { ...relicsByProductTypeId.value, [productTypeId]: product.relics }
    } catch (e) {
      requestedProductTypeIds.delete(productTypeId)
      error.value = e instanceof Error ? e.message : 'Failed to read the relics of the product'
    }
  }

  function relicsOf(productTypeId: number): ProfitMarginRelic[] {
    return relicsByProductTypeId.value[productTypeId] ?? []
  }

  return { error, fetchRelics, relicsOf }
})
