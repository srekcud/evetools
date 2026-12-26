import type { PlacedActionJob } from '@/stores/group-industry/types'

export interface LaunchJobSplitGroup {
  count: number
  runs: number
}

export interface LaunchJobSplitRow {
  characterName: string | null
  groups: LaunchJobSplitGroup[]
  jobCount: number
  runCount: number
  copyText: string
}

export function launchJobSplitOf(jobs: readonly PlacedActionJob[]): LaunchJobSplitRow[] {
  const groupsByCharacter = new Map<string | null, LaunchJobSplitGroup[]>()
  for (const job of jobs) {
    groupsByCharacter.set(job.characterName, [...(groupsByCharacter.get(job.characterName) ?? []), { count: job.count, runs: job.runs }])
  }
  return [...groupsByCharacter].map(([characterName, groups]) => ({
    characterName,
    groups,
    jobCount: groups.reduce((total, group) => total + group.count, 0),
    runCount: groups.reduce((total, group) => total + group.count * group.runs, 0),
    copyText: groups.map(group => `${group.count} × ${group.runs}`).join('\n'),
  }))
}
