import { apiRequest } from '@/services/api'

export async function searchStructureResults<T>(query: string): Promise<T[]> {
  const body = await apiRequest<{ results: T[], searchFailed: boolean }>(`/shopping-list/search-structures?q=${encodeURIComponent(query)}`)
  if (body.searchFailed) {
    throw new Error('Structure search unavailable')
  }
  return body.results
}
