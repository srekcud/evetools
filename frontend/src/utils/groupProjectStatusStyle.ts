import type { GroupProjectStatus } from '@/stores/group-industry/types'

export interface GroupProjectStatusStyle {
  bg: string
  text: string
  border: string
}

export const GROUP_PROJECT_STATUS_STYLES: Record<GroupProjectStatus, GroupProjectStatusStyle> = {
  draft: { bg: 'bg-slate-700', text: 'text-slate-400', border: 'border-slate-600' },
  published: { bg: 'bg-violet-500/15', text: 'text-violet-400', border: 'border-violet-500/20' },
  in_progress: { bg: 'bg-cyan-500/15', text: 'text-cyan-400', border: 'border-cyan-500/20' },
  selling: { bg: 'bg-violet-500/15', text: 'text-violet-400', border: 'border-violet-500/20' },
  completed: { bg: 'bg-emerald-500/15', text: 'text-emerald-400', border: 'border-emerald-500/20' },
}
