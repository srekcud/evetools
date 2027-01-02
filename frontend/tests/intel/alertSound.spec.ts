import { ALERT_MAX_PEAK_GAIN, alertToneSchedule, playAlertSound } from '@/intel/alertSound'
import { DEFAULT_ALERT_SETTINGS } from '@/intel/alertSettings'

const LEGACY_BEEP_PEAK_GAIN = 0.15

type Scheduled = { frequencyHz: number; startSeconds: number; stopSeconds: number; peakGain: number }

const scheduled: Scheduled[] = []
let resumeCalls = 0

class FakeAudioParam {
  value = 0
  peak = 0
  setValueAtTime(value: number): void {
    this.peak = Math.max(this.peak, value)
  }
  linearRampToValueAtTime(value: number): void {
    this.peak = Math.max(this.peak, value)
  }
  exponentialRampToValueAtTime(value: number): void {
    this.peak = Math.max(this.peak, value)
  }
}

class FakeAudioContext {
  currentTime = 0
  destination = {}
  async resume(): Promise<void> {
    resumeCalls += 1
  }
  createGain() {
    const gain = { gain: new FakeAudioParam(), connect: (target: unknown) => target }
    return gain
  }
  createOscillator() {
    const oscillator = {
      frequency: new FakeAudioParam(),
      type: 'sine',
      connect: (target: { gain?: FakeAudioParam }) => {
        oscillator.target = target
        return target
      },
      target: undefined as { gain?: FakeAudioParam } | undefined,
      start: (when = 0) => {
        oscillator.startSeconds = when
      },
      stop: (when = 0) => {
        scheduled.push({
          frequencyHz: oscillator.frequency.value,
          startSeconds: oscillator.startSeconds,
          stopSeconds: when,
          peakGain: oscillator.target?.gain?.peak ?? 0,
        })
      },
      startSeconds: 0,
    }
    return oscillator
  }
}

beforeEach(() => {
  scheduled.length = 0
  resumeCalls = 0
  vi.stubGlobal('AudioContext', FakeAudioContext)
})

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('alert tone schedule', () => {
  it('lasts about one second', () => {
    const tones = alertToneSchedule(0.8)
    const end = Math.max(...tones.map(tone => tone.startSeconds + tone.durationSeconds))

    expect(end).toBeGreaterThanOrEqual(0.9)
    expect(end).toBeLessThanOrEqual(1.3)
  })

  it('alternates two distinct tones and repeats the pair two or three times', () => {
    const tones = alertToneSchedule(0.8)
    const frequencies = tones.map(tone => tone.frequencyHz)

    expect(new Set(frequencies).size).toBe(2)
    expect(tones.length).toBeGreaterThanOrEqual(4)
    expect(tones.length).toBeLessThanOrEqual(6)
    expect(tones.length % 2).toBe(0)
    tones.forEach((tone, index) => expect(tone.frequencyHz).toBe(frequencies[index % 2]))
  })

  it('never overlaps two tones', () => {
    const tones = alertToneSchedule(0.8)

    tones.slice(1).forEach((tone, index) => {
      expect(tone.startSeconds).toBeGreaterThanOrEqual(tones[index].startSeconds + tones[index].durationSeconds)
    })
  })

  it('is louder than the former beep at the default volume', () => {
    const peak = Math.max(...alertToneSchedule(DEFAULT_ALERT_SETTINGS.soundVolume).map(tone => tone.peakGain))

    expect(peak).toBeGreaterThan(LEGACY_BEEP_PEAK_GAIN * 2)
  })

  it('scales the peak gain with the volume and never exceeds the maximum', () => {
    const peakAt = (volume: number) => Math.max(...alertToneSchedule(volume).map(tone => tone.peakGain))

    expect(peakAt(0.5)).toBeCloseTo(peakAt(1) / 2, 5)
    expect(peakAt(1)).toBe(ALERT_MAX_PEAK_GAIN)
    expect(peakAt(3)).toBe(ALERT_MAX_PEAK_GAIN)
  })

  it('is silent at volume zero', () => {
    expect(alertToneSchedule(0)).toEqual([])
  })
})

describe('play alert sound', () => {
  it('unlocks the audio context and starts one oscillator per tone', async () => {
    await playAlertSound(0.8)

    expect(resumeCalls).toBe(1)
    expect(scheduled).toHaveLength(alertToneSchedule(0.8).length)
    expect(scheduled.map(tone => tone.frequencyHz)).toEqual(alertToneSchedule(0.8).map(tone => tone.frequencyHz))
  })

  it('plays nothing at volume zero', async () => {
    await playAlertSound(0)

    expect(scheduled).toEqual([])
  })
})
