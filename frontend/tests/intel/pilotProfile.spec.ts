import { formatSecurityStatus, securityTone } from '@/intel/pilotProfile'

describe('pilot profile security status', () => {
  it('shows one decimal with its sign and nothing when the status is unknown', () => {
    expect(formatSecurityStatus(-4.23)).toBe('-4.2')
    expect(formatSecurityStatus(5)).toBe('5.0')
    expect(formatSecurityStatus(0)).toBe('0.0')
    expect(formatSecurityStatus(null)).toBeNull()
  })

  it('flags a negative status, as an outlaw status, and keeps zero neutral', () => {
    expect(securityTone(-0.5)).toBe('negative')
    expect(securityTone(0)).toBe('neutral')
    expect(securityTone(2.4)).toBe('positive')
  })
})
