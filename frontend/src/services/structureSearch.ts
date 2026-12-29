import { safeJsonParse } from '@/services/api'

export async function readStructureSearchResults<T>(response: Response): Promise<T[]> {
  if (!response.ok) {
    throw new Error(`Structure search failed with status ${response.status}`)
  }
  const body = await safeJsonParse<{ results: T[], searchFailed: boolean }>(response)
  if (body.searchFailed) {
    throw new Error('Structure search unavailable')
  }
  return body.results
}
