import { reportAgeBand, type ReportAgeBand } from '@/intel/reportAge'

export const BUTTON_BASE_CLASS = 'rounded border px-3 py-1 font-display text-[13px] font-semibold uppercase tracking-wider transition-colors disabled:cursor-not-allowed disabled:opacity-50'
export const BUTTON_DEFAULT_CLASS = `${BUTTON_BASE_CLASS} border-slate-600 bg-slate-900 text-slate-300 hover:border-slate-500 hover:text-slate-100`
export const BUTTON_PRIMARY_CLASS = `${BUTTON_BASE_CLASS} border-cyan-600 bg-cyan-600 text-white hover:bg-cyan-500`
export const BUTTON_ACCENT_CLASS = `${BUTTON_BASE_CLASS} border-cyan-400/40 bg-transparent text-cyan-400 hover:bg-cyan-400/10`
export const BUTTON_DANGER_CLASS = `${BUTTON_BASE_CLASS} border-red-400/50 bg-transparent text-red-400 hover:bg-red-400/10`
export const BUTTON_SMALL_CLASS = '!px-2 !py-0.5 !text-[11.5px]'
export const THREAT_ALERT_FRAME_CLASS = 'shadow-[inset_0_0_0_2px_rgb(248_113_113/0.8)]'
export const THREAT_ALERT_PULSE_CLASS = 'intel-threat-pulse'
export const FIELD_CLASS = 'h-8 rounded border border-slate-600 bg-slate-900 px-2.5 text-[13px] text-slate-300 placeholder:text-slate-500 focus:border-cyan-500 focus:outline-none'
export const LABEL_CLASS = 'font-display text-xs font-semibold uppercase tracking-[0.12em] text-slate-500'
export const CHECKBOX_CLASS = 'h-3.5 w-3.5 rounded border-slate-600 bg-slate-800 accent-cyan-500'
export const TABLE_HEAD_CLASS = 'whitespace-nowrap border-b border-slate-800 px-3 py-2 text-left font-display text-xs font-semibold uppercase tracking-[0.12em] text-slate-500'
export const TABLE_CELL_CLASS = 'border-b border-slate-800/50 px-3 py-2 align-middle text-[13px]'

export const REPORT_BAND_CLASS = {
  fresh: 'text-red-400 border-red-400',
  recent: 'text-orange-400 border-orange-400',
  aging: 'text-amber-400 border-amber-400',
  clear: 'text-emerald-400 border-emerald-400',
  old: 'text-slate-500 border-slate-500',
} as const satisfies Record<ReportAgeBand, string>

interface ThreatToneClasses {
  banner: string
  figure: string
  label: string
  detail: string
}

const THREAT_TONE_CLASS = {
  fresh: {
    banner: 'border-red-400 from-red-400/20 to-red-400/5',
    figure: 'text-red-400',
    label: 'text-red-300',
    detail: 'text-red-300',
  },
  recent: {
    banner: 'border-orange-400 from-orange-400/20 to-orange-400/5',
    figure: 'text-orange-400',
    label: 'text-orange-300',
    detail: 'text-orange-300',
  },
  aging: {
    banner: 'border-amber-400 from-amber-400/20 to-amber-400/5',
    figure: 'text-amber-400',
    label: 'text-amber-300',
    detail: 'text-amber-300',
  },
} as const satisfies Record<'fresh' | 'recent' | 'aging', ThreatToneClasses>

export function threatToneClass(ageSeconds: number): ThreatToneClasses {
  const band = reportAgeBand(ageSeconds, 'hostile')
  return band === 'fresh' || band === 'recent' ? THREAT_TONE_CLASS[band] : THREAT_TONE_CLASS.aging
}
