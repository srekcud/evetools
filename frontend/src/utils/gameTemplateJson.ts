const FLOAT_KEYS: ReadonlySet<string> = new Set(['Diam', 'La', 'Lo'])
const NON_ASCII = /[\u0080-￿]/g
const UNICODE_ESCAPE_DIGITS = 4

function escapedText(text: string): string {
  return JSON.stringify(text).replace(NON_ASCII, character => `\\u${character.charCodeAt(0).toString(16).padStart(UNICODE_ESCAPE_DIGITS, '0')}`)
}

function numberText(key: string, value: number): string {
  if (!Number.isFinite(value)) throw new Error(`Cannot write the non-finite number at ${key}`)
  return FLOAT_KEYS.has(key) && Number.isSafeInteger(value) ? `${value}.0` : String(value)
}

export function gameTemplateJson(value: unknown, key = ''): string {
  if (value === null) return 'null'
  if (typeof value === 'number') return numberText(key, value)
  if (typeof value === 'string') return escapedText(value)
  if (typeof value === 'boolean') return String(value)
  if (Array.isArray(value)) return `[${value.map(item => gameTemplateJson(item, key)).join(', ')}]`
  if (typeof value === 'object') {
    const entries = value as Record<string, unknown>
    return `{${Object.keys(entries).sort().map(name => `${escapedText(name)}: ${gameTemplateJson(entries[name], name)}`).join(', ')}}`
  }
  throw new Error(`Cannot write a ${typeof value} at ${key} in a game template`)
}
