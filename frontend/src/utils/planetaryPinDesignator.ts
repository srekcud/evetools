const ALPHABET = '123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ'
const BASE = ALPHABET.length - 1
const DESIGNATOR_LENGTH = 5
const DASH_POSITION = 2

export function pinDesignatorOf(pinId: number): string {
  const digits = Array.from({ length: DESIGNATOR_LENGTH }, (_, rank) => ALPHABET[Math.floor(pinId / BASE ** rank) % BASE]).join('')
  return `${digits.slice(0, DASH_POSITION)}-${digits.slice(DASH_POSITION)}`
}
