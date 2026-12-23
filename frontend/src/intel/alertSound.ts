const BEEP_FREQUENCY_HZ = 880
const BEEP_DURATION_SECONDS = 0.18
const BEEP_PEAK_GAIN = 0.15
const BEEP_FADE_FLOOR = 0.0001

let audioContext: AudioContext | null = null

function sharedAudioContext(): AudioContext | null {
  if (typeof AudioContext === 'undefined') return null
  if (audioContext === null) audioContext = new AudioContext()
  return audioContext
}

export async function playAlertBeep(): Promise<void> {
  const context = sharedAudioContext()
  if (context === null) return
  await context.resume()
  const oscillator = context.createOscillator()
  const gain = context.createGain()
  oscillator.frequency.value = BEEP_FREQUENCY_HZ
  gain.gain.setValueAtTime(BEEP_PEAK_GAIN, context.currentTime)
  gain.gain.exponentialRampToValueAtTime(BEEP_FADE_FLOOR, context.currentTime + BEEP_DURATION_SECONDS)
  oscillator.connect(gain).connect(context.destination)
  oscillator.start()
  oscillator.stop(context.currentTime + BEEP_DURATION_SECONDS)
}
