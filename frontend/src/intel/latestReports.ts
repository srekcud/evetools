import type { ChannelReport } from '@/intel/chatLogWatcher'

export function latestReportBySystem(reportsMostRecentFirst: ChannelReport[]): Map<number, ChannelReport> {
  const latest = new Map<number, ChannelReport>()
  for (const report of reportsMostRecentFirst) {
    if (!latest.has(report.system.id)) latest.set(report.system.id, report)
  }
  return latest
}
