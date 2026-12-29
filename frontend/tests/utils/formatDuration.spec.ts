import { formatDuration } from '@/utils/formatDuration'

describe('formatDuration', () => {
  describe('compact style', () => {
    it('shows seconds under a minute and minutes under an hour', () => {
      expect(formatDuration(45)).toBe('45s')
      expect(formatDuration(0)).toBe('0s')
      expect(formatDuration(300)).toBe('5m')
    })

    it('shows hours with their remaining minutes and days with their remaining hours', () => {
      expect(formatDuration(3_660)).toBe('1h 1m')
      expect(formatDuration(7_200)).toBe('2h')
      expect(formatDuration(90_000)).toBe('1d 1h')
      expect(formatDuration(86_400)).toBe('1d')
    })

    it('shows the unknown marker for a missing duration', () => {
      expect(formatDuration(null)).toBe('---')
      expect(formatDuration(undefined)).toBe('---')
    })

    it('replaces a missing or non-positive duration with the requested placeholder', () => {
      expect(formatDuration(null, { placeholder: '-' })).toBe('-')
      expect(formatDuration(0, { placeholder: '-' })).toBe('-')
      expect(formatDuration(-5, { placeholder: '-' })).toBe('-')
      expect(formatDuration(3_600 + 120, { placeholder: '-' })).toBe('1h 2m')
    })
  })

  describe('clock style', () => {
    it('shows whole minutes under an hour and padded minutes from an hour', () => {
      expect(formatDuration(30, { style: 'clock' })).toBe('0 min')
      expect(formatDuration(5 * 60, { style: 'clock' })).toBe('5 min')
      expect(formatDuration(3_600, { style: 'clock' })).toBe('1 h 00')
      expect(formatDuration(3_600 + 5 * 60, { style: 'clock' })).toBe('1 h 05')
      expect(formatDuration(26 * 3_600 + 40 * 60, { style: 'clock' })).toBe('26 h 40')
    })
  })

  describe('padded minutes style', () => {
    it('keeps the minutes next to the hours and never switches to days', () => {
      expect(formatDuration(30, { style: 'paddedMinutes' })).toBe('0m')
      expect(formatDuration(5 * 60, { style: 'paddedMinutes' })).toBe('5m')
      expect(formatDuration(3_600, { style: 'paddedMinutes' })).toBe('1h 00m')
      expect(formatDuration(3_600 + 5 * 60, { style: 'paddedMinutes' })).toBe('1h 05m')
      expect(formatDuration(26 * 3_600 + 40 * 60, { style: 'paddedMinutes' })).toBe('26h 40m')
    })
  })
})
