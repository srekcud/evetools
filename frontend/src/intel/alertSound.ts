export const ALERT_MAX_PEAK_GAIN = 0.6

const ALERT_TONE_FREQUENCIES_HZ = [660, 990] as const
const ALERT_TONE_SECONDS = 0.16
const ALERT_TONE_GAP_SECONDS = 0.02
const ALERT_PAIR_REPEATS = 3
const ALERT_ATTACK_SECONDS = 0.01
const ALERT_FADE_FLOOR = 0.0001
const ALERT_WAVEFORM: OscillatorType = 'square'

export type AlertTone = {
  frequencyHz: number
  startSeconds: number
  durationSeconds: number
  peakGain: number
}

let audioContext: AudioContext | null = null

function sharedAudioContext(): AudioContext | null {
  if (typeof AudioContext === 'undefined') return null
  if (audioContext === null) audioContext = new AudioContext()
  return audioContext
}

export function alertToneSchedule(volume: number): AlertTone[] {
  const peakGain = Math.min(Math.max(volume, 0), 1) * ALERT_MAX_PEAK_GAIN
  if (peakGain <= 0) return []
  const tones: AlertTone[] = []
  for (let repeat = 0; repeat < ALERT_PAIR_REPEATS; repeat += 1) {
    ALERT_TONE_FREQUENCIES_HZ.forEach(frequencyHz => {
      tones.push({
        frequencyHz,
        startSeconds: tones.length * (ALERT_TONE_SECONDS + ALERT_TONE_GAP_SECONDS),
        durationSeconds: ALERT_TONE_SECONDS,
        peakGain,
      })
    })
  }
  return tones
}

function scheduleTone(context: AudioContext, tone: AlertTone, originSeconds: number): void {
  const oscillator = context.createOscillator()
  const gain = context.createGain()
  const startAt = originSeconds + tone.startSeconds
  const stopAt = startAt + tone.durationSeconds
  oscillator.type = ALERT_WAVEFORM
  oscillator.frequency.value = tone.frequencyHz
  gain.gain.setValueAtTime(ALERT_FADE_FLOOR, startAt)
  gain.gain.linearRampToValueAtTime(tone.peakGain, startAt + ALERT_ATTACK_SECONDS)
  gain.gain.exponentialRampToValueAtTime(ALERT_FADE_FLOOR, stopAt)
  oscillator.connect(gain).connect(context.destination)
  oscillator.start(startAt)
  oscillator.stop(stopAt)
}

export async function playAlertSound(volume: number): Promise<void> {
  const tones = alertToneSchedule(volume)
  const context = sharedAudioContext()
  if (context === null) return
  await context.resume()
  if (tones.length === 0) return
  tones.forEach(tone => scheduleTone(context, tone, context.currentTime))
}
