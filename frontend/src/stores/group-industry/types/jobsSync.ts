import type { components } from '@/types/api.generated'

export type ProjectJobsSync = components['schemas']['ProjectJobsSync']

export type JobsSyncInstaller = ProjectJobsSync['installers'][number]

export type UnassignedJob = components['schemas']['UnassignedJob']

export type UnassignedJobCandidate = UnassignedJob['candidates'][number]
