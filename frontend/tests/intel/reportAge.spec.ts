import { formatReportAge, reportAgeBand } from '@/intel/reportAge'

describe('report age', () => {
  it('bands a hostile report by age at 2, 5 and 15 minutes and shows a clear report as clear whatever its age', () => {
    expect([0, 119, 120, 299, 300, 899, 900, 7200].map(ageSeconds => reportAgeBand(ageSeconds, 'hostile'))).toEqual([
      'fresh',
      'fresh',
      'recent',
      'recent',
      'aging',
      'aging',
      'old',
      'old',
    ])
    expect([10, 400, 5000].map(ageSeconds => reportAgeBand(ageSeconds, 'clear'))).toEqual(['clear', 'clear', 'clear'])
  })

  it('formats an age as minutes and seconds and gives no age for a negative or non finite value', () => {
    expect([0, 5, 75, 600, 2999].map(formatReportAge)).toEqual(['0:00', '0:05', '1:15', '10:00', '49:59'])
    expect([-1, Number.NaN, Number.POSITIVE_INFINITY].map(formatReportAge)).toEqual([null, null, null])
  })
})
