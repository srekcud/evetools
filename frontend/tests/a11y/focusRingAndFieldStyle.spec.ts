import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

const stylesheet = readFileSync(resolve(__dirname, '../../src/style.css'), 'utf8')

const MINIMUM_CONTROL_CONTRAST = 3
const SLATE_900 = '#0f172a'
const SLATE_800 = '#1e293b'

function utilityBody(name: string): string {
  const match = stylesheet.match(new RegExp(`@utility ${name} \\{([\\s\\S]*?)\\n\\}`))
  if (!match) throw new Error(`No @utility ${name} in style.css`)
  return match[1]
}

function luminance(hex: string): number {
  const [red, green, blue] = [1, 3, 5].map((start) => {
    const channel = parseInt(hex.slice(start, start + 2), 16) / 255
    return channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4
  })
  return 0.2126 * red + 0.7152 * green + 0.0722 * blue
}

function contrast(foreground: string, background: string): number {
  const [lighter, darker] = [luminance(foreground), luminance(background)].sort((a, b) => b - a)
  return (lighter + 0.05) / (darker + 0.05)
}

describe('global focus ring in style.css', () => {
  it('draws a 2px cyan outline offset by 2px on every focus-visible element', () => {
    const rule = stylesheet.match(/:focus-visible\s*\{([^}]*)\}/)

    expect(rule).not.toBeNull()
    expect(rule![1]).toMatch(/outline:\s*2px solid var\(--color-cyan-400\)/)
    expect(rule![1]).toMatch(/outline-offset:\s*2px/)
  })
})

describe('field border token', () => {
  it('is #6b7a90', () => {
    expect(stylesheet).toMatch(/--color-field-border:\s*#6b7a90/)
  })

  it.each([
    ['slate-900', SLATE_900],
    ['slate-800', SLATE_800],
  ])('reaches 3:1 on %s so a control can be identified', (_name, background) => {
    expect(contrast('#6b7a90', background)).toBeGreaterThanOrEqual(MINIMUM_CONTROL_CONTRAST)
  })
})

describe('@utility field', () => {
  it('draws the field border with the field token and a cyan focus ring', () => {
    const body = utilityBody('field')

    expect(body).toContain('border-field-border')
    expect(body).toMatch(/focus-visible:outline-2/)
    expect(body).toMatch(/focus-visible:outline-cyan-400/)
  })
})

describe('@utility reveal-on-hover', () => {
  it.each([
    'opacity-0',
    'group-hover:opacity-100',
    'group-focus-within:opacity-100',
    'focus-visible:opacity-100',
  ])('uses %s', (token) => {
    expect(utilityBody('reveal-on-hover')).toContain(token)
  })

  it('stays visible when the device cannot hover', () => {
    expect(utilityBody('reveal-on-hover')).toMatch(/hover:none/)
  })
})
