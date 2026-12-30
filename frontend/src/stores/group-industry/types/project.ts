import type { components } from '@/types/api.generated'

export type GroupProject = components['schemas']['IndustryProject']

export type GroupProjectStatus = GroupProject['status']

export type GroupMemberRole = components['schemas']['ProjectParticipant']['role']

export type GroupMemberStatus = components['schemas']['ProjectParticipant']['status']

export type ContributionType = components['schemas']['IndustryProjectContribution']['type']

export type ContributionStatus = components['schemas']['IndustryProjectContribution']['status']

// --- Project ---

export type GroupProjectItem = GroupProject['items'][number]

export type ProjectTemplate = components['schemas']['IndustryProjectTemplate']

export type SaveProjectTemplateInput = {
  projectId: string
  name: string
  sharedWithCorporation: boolean
}

// --- BOM ---

export type ProjectBomLine = components['schemas']['ProjectBomLine']
export type BomItem = ProjectBomLine
export type JobGroup = NonNullable<BomItem['jobGroup']>
export type JobMatch = BomItem['jobMatches'][number]
export type JobLocations = NonNullable<JobMatch['locations']>
export type JobLocation = JobLocations['blueprint']
export type JobLocationStatus = JobLocation['status']
export type ProjectPurchase = BomItem['purchases'][number]
export type LineReservation = BomItem['reservations'][number]
export type PendingContribution = BomItem['pendingContributions'][number]
export type InventionConfidence = NonNullable<BomItem['inventionConfidence']>

export type MatchJobsResult = components['schemas']['MatchJobsResult']
export type CharacterMatchFailure = MatchJobsResult['failedCharacters'][number]
export type LineMatchFailure = MatchJobsResult['failedLines'][number]
export type LineMatchFailureReason = LineMatchFailure['reason']
export type MatchJobsFailures = Pick<MatchJobsResult, 'failedCharacters' | 'failedLines'>
