import { projectDisplayNameOf } from './projectDisplayName'
import type { GroupProject } from '@/stores/group-industry/types'

const COMPLETED_PROJECT_STATUS = 'completed'

export type ProjectChoice = { id: string; name: string }

export function ongoingProjectChoices(projects: Pick<GroupProject, 'id' | 'name' | 'items' | 'status'>[]): ProjectChoice[] {
  return projects
    .filter(candidate => candidate.status !== COMPLETED_PROJECT_STATUS)
    .map(candidate => ({ id: candidate.id, name: projectDisplayNameOf(candidate) }))
}
