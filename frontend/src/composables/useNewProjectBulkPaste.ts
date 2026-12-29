import { ref, type Ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useProjectsStore } from '@/stores/industry/projects'
import type { SearchResult } from '@/stores/industry/types'
import type { ProjectItem } from '@/components/group-industry/new-project/newProjectItem'
import { parseBulkLine, splitBulkLines, type BulkLineRequest, type BulkRejectedLine } from '@/components/group-industry/bulkPasteLines'

export type BulkLineResult =
  | { line: string; status: 'recognized'; items: ProjectItem[] }
  | { line: string; status: 'unknown'; request: BulkLineRequest; suggestion: SearchResult | null }
  | ({ line: string; status: 'invalid' } & BulkRejectedLine)

function lookupKey(typeName: string): string {
  return typeName.toLowerCase()
}

function bulkItemsOf(request: BulkLineRequest, product: SearchResult): ProjectItem[] {
  return Array.from({ length: request.copies }, () => ({
    typeId: product.typeId,
    typeName: product.typeName,
    meLevel: request.meLevel,
    teLevel: request.teLevel,
    runs: request.runs,
  }))
}

function resolveBulkLine(line: string, catalogs: Map<string, SearchResult[]>): BulkLineResult {
  const parsed = parseBulkLine(line)
  if ('rejection' in parsed) return { line, status: 'invalid', ...parsed }

  const candidates = catalogs.get(lookupKey(parsed.request.typeName)) ?? []
  const exactMatch = candidates.find(candidate => lookupKey(candidate.typeName) === lookupKey(parsed.request.typeName))
  if (exactMatch !== undefined) {
    return { line, status: 'recognized', items: bulkItemsOf(parsed.request, exactMatch) }
  }
  return { line, status: 'unknown', request: parsed.request, suggestion: candidates[0] ?? null }
}

export function useNewProjectBulkPaste(items: Ref<ProjectItem[]>, errorMsg: Ref<string | null>) {
  const { t } = useI18n()
  const projectsStore = useProjectsStore()

  const bulkText = ref('')
  const isParsingBulk = ref(false)
  const bulkResults = ref<BulkLineResult[]>([])

  async function lookupBulkCatalogs(lines: string[]): Promise<Map<string, SearchResult[]> | null> {
    const typeNames = new Set<string>()
    for (const line of lines) {
      const parsed = parseBulkLine(line)
      if ('request' in parsed) typeNames.add(parsed.request.typeName)
    }

    const catalogs = new Map<string, SearchResult[]>()
    try {
      await Promise.all([...typeNames].map(async typeName => {
        catalogs.set(lookupKey(typeName), await projectsStore.findManufacturableProducts(typeName))
      }))
    } catch {
      errorMsg.value = t('groupIndustry.modals.newProject.bulkLookupFailed')
      return null
    }
    return catalogs
  }

  async function parseBulkText() {
    const lines = splitBulkLines(bulkText.value)
    if (lines.length === 0) return
    isParsingBulk.value = true
    errorMsg.value = null

    const catalogs = await lookupBulkCatalogs(lines)
    if (catalogs === null) {
      isParsingBulk.value = false
      return
    }

    const results = lines.map(line => resolveBulkLine(line, catalogs))
    for (const result of results) {
      if (result.status === 'recognized') items.value.push(...result.items)
    }
    bulkResults.value = results
    bulkText.value = results.filter(result => result.status !== 'recognized').map(result => result.line).join('\n')
    isParsingBulk.value = false
  }

  function acceptSuggestion(index: number) {
    const result = bulkResults.value[index]
    if (result.status !== 'unknown' || result.suggestion === null) return
    const acceptedItems = bulkItemsOf(result.request, result.suggestion)
    items.value.push(...acceptedItems)
    bulkResults.value[index] = { line: result.line, status: 'recognized', items: acceptedItems }
    const remainingLines = splitBulkLines(bulkText.value)
    const lineIndex = remainingLines.indexOf(result.line)
    if (lineIndex >= 0) remainingLines.splice(lineIndex, 1)
    bulkText.value = remainingLines.join('\n')
  }

  async function correctBulkLine(index: number) {
    const result = bulkResults.value[index]
    if (result.status !== 'invalid' || result.rejection !== 'copiesSyntax') return
    isParsingBulk.value = true
    errorMsg.value = null

    const catalogs = await lookupBulkCatalogs([result.correctedLine])
    if (catalogs === null) {
      isParsingBulk.value = false
      return
    }

    const corrected = resolveBulkLine(result.correctedLine, catalogs)
    const lines = splitBulkLines(bulkText.value)
    const lineIndex = lines.indexOf(result.line)
    if (corrected.status === 'recognized') {
      items.value.push(...corrected.items)
      if (lineIndex >= 0) lines.splice(lineIndex, 1)
    } else if (lineIndex >= 0) {
      lines[lineIndex] = result.correctedLine
    }
    bulkText.value = lines.join('\n')
    bulkResults.value[index] = corrected
    isParsingBulk.value = false
  }

  function reset() {
    bulkText.value = ''
    bulkResults.value = []
    isParsingBulk.value = false
  }

  return { bulkText, isParsingBulk, bulkResults, parseBulkText, acceptSuggestion, correctBulkLine, reset }
}
