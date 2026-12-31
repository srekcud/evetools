import type { BomItem, ChainNode, JobMatch } from '@/stores/group-industry/types'

export interface GroupJobMatch {
  match: JobMatch
  lineCount: number
}

export interface CopyGroupTotals {
  runs: number | null
  matchedRuns: number | undefined
  jobMatches: GroupJobMatch[]
}

export function copyGroupTotalsOf(members: ChainNode[], bomItemOf: (node: ChainNode) => BomItem | undefined): CopyGroupTotals {
  const bomItems = members.flatMap(member => {
    const item = bomItemOf(member)
    return item === undefined ? [] : [item]
  })
  const knownRuns = members.flatMap(member => (member.runs === null ? [] : [member.runs]))
  const matchedRunsOfLines = bomItems.flatMap(item => (item.matchedRuns === undefined ? [] : [item.matchedRuns]))
  const jobMatchByEsiJobId = new Map<number, GroupJobMatch>()
  for (const jobMatch of bomItems.flatMap(item => item.jobMatches ?? [])) {
    const existing = jobMatchByEsiJobId.get(jobMatch.esiJobId)
    if (existing === undefined) {
      jobMatchByEsiJobId.set(jobMatch.esiJobId, { match: jobMatch, lineCount: 1 })
      continue
    }
    existing.match = { ...existing.match, runs: existing.match.runs + jobMatch.runs }
    existing.lineCount += 1
  }
  return {
    runs: knownRuns.length < members.length ? null : knownRuns.reduce((total, runs) => total + runs, 0),
    matchedRuns: matchedRunsOfLines.length === 0 ? undefined : matchedRunsOfLines.reduce((total, runs) => total + runs, 0),
    jobMatches: [...jobMatchByEsiJobId.values()],
  }
}
