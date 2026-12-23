export type MiningFigureNoteTone = 'muted' | 'warning'

export interface MiningFigureCell {
  key: string
  label: string
  text: string | null
  loading?: boolean
  note?: string | null
  noteTone?: MiningFigureNoteTone
}
