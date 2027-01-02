import { formatCountdown } from '@/components/group-industry/jobCountdown'

const ENDS_AT = '2026-11-09T12:00:00+00:00'
const ENDS_AT_MS = Date.parse(ENDS_AT)
const withDays = (days: number, clock: string) => `${days}d ${clock}`

describe('formatCountdown', () => {
  it('shows hours, minutes and seconds left before the end of the jobs', () => {
    expect(formatCountdown(ENDS_AT, ENDS_AT_MS - 3_725_000, withDays)).toBe('01:02:05')
  })

  it('pads each unit to two digits and keeps counting past ten hours', () => {
    expect(formatCountdown(ENDS_AT, ENDS_AT_MS - 36_000_000 - 7_000, withDays)).toBe('10:00:07')
  })

  it('splits a countdown of a day or more into days and a clock under twenty-four hours', () => {
    expect({
      oneDay: formatCountdown(ENDS_AT, ENDS_AT_MS - 86_400_000, withDays),
      hexiteRun: formatCountdown(ENDS_AT, ENDS_AT_MS - (105 * 3600 + 44 * 60 + 34) * 1000, withDays),
    }).toEqual({ oneDay: '1d 00:00:00', hexiteRun: '4d 09:44:34' })
  })

  it('returns null, distinct from any time, once the end is reached or passed', () => {
    expect({
      atTheEnd: formatCountdown(ENDS_AT, ENDS_AT_MS, withDays),
      afterTheEnd: formatCountdown(ENDS_AT, ENDS_AT_MS + 90_000, withDays),
    }).toEqual({ atTheEnd: null, afterTheEnd: null })
  })
})
