import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

const stylesheet = readFileSync(resolve(__dirname, '../../src/style.css'), 'utf8')
const defaultTheme = readFileSync(resolve(__dirname, '../../node_modules/tailwindcss/theme.css'), 'utf8')

const MINIMUM_TEXT_CONTRAST = 4.5
const BACKDROP_BEHIND_TRANSPARENT_BUTTONS = 'slate-900'
const UTILITIES = ['btn-primary', 'btn-secondary', 'btn-danger', 'btn-ghost', 'btn-success', 'btn-warning'] as const

function utilityTokens(name: string): string[] {
  const match = stylesheet.match(new RegExp(`@utility ${name} \\{([^}]*)\\}`))
  if (!match) throw new Error(`No @utility ${name} in style.css`)
  return match[1].replace(/@apply/g, ' ').split(/\s+/).filter(Boolean)
}

function themeColor(shade: string): string {
  const overridden = stylesheet.match(new RegExp(`--color-${shade}:\\s*(#[0-9a-fA-F]{6})`))
  if (overridden) return overridden[1]
  const base = defaultTheme.match(new RegExp(`--color-${shade}:\\s*([^;]+);`))
  if (!base) throw new Error(`Unknown colour ${shade}`)
  return base[1].trim()
}

function linearChannels(value: string): [number, number, number] {
  if (value.startsWith('#')) {
    const channels = [1, 3, 5].map((start) => parseInt(value.slice(start, start + 2), 16) / 255)
    return channels.map((channel) => (channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4)) as [number, number, number]
  }
  const parsed = value.match(/oklch\(([\d.]+)% ([\d.]+) ([\d.]+)\)/)
  if (!parsed) throw new Error(`Unsupported colour ${value}`)
  const lightness = Number(parsed[1]) / 100
  const chroma = Number(parsed[2])
  const hue = (Number(parsed[3]) * Math.PI) / 180
  const a = chroma * Math.cos(hue)
  const b = chroma * Math.sin(hue)
  const l = (lightness + 0.3963377774 * a + 0.2158037573 * b) ** 3
  const m = (lightness - 0.1055613458 * a - 0.0638541728 * b) ** 3
  const s = (lightness - 0.0894841775 * a - 1.291485548 * b) ** 3
  const red = 4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s
  const green = -1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s
  const blue = -0.0041960863 * l - 0.7034186147 * m + 1.707614701 * s
  return [red, green, blue].map((channel) => Math.min(1, Math.max(0, channel))) as [number, number, number]
}

function luminance(shade: string): number {
  if (shade === 'white') return 1
  const [red, green, blue] = linearChannels(themeColor(shade))
  return 0.2126 * red + 0.7152 * green + 0.0722 * blue
}

function contrast(foreground: string, background: string): number {
  const [lighter, darker] = [luminance(foreground), luminance(background)].sort((x, y) => y - x)
  return (lighter + 0.05) / (darker + 0.05)
}

function shadeOf(tokens: string[], pattern: RegExp): string | undefined {
  return tokens.map((token) => token.match(pattern)?.[1]).find((shade) => shade !== undefined)
}

function states(name: string) {
  const tokens = utilityTokens(name)
  const restBackground = shadeOf(tokens, /^bg-((?:[a-z]+-\d+))$/) ?? BACKDROP_BEHIND_TRANSPARENT_BUTTONS
  const restText = shadeOf(tokens, /^text-(white|[a-z]+-\d+)$/) as string
  const hoverBackground = shadeOf(tokens, /^(?:not-disabled:)?hover:bg-([a-z]+-\d+)$/) ?? restBackground
  const hoverText = shadeOf(tokens, /^(?:not-disabled:)?hover:text-(white|[a-z]+-\d+)$/) ?? restText
  return { tokens, restBackground, restText, hoverBackground, hoverText }
}

describe('HUD button utilities in style.css', () => {
  it.each(UTILITIES)('defines %s with the HUD shape, typography, focus and disabled style', (name) => {
    const { tokens } = states(name)

    expect(tokens).toContain('rounded-sm')
    expect(tokens).toContain('border')
    expect(tokens).toContain('font-display')
    expect(tokens).toContain('uppercase')
    expect(tokens.some((token) => token.startsWith('focus-visible:outline'))).toBe(true)
    expect(tokens).toContain('disabled:opacity-50')
    expect(tokens).toContain('disabled:cursor-not-allowed')
  })

  it.each(UTILITIES)('keeps %s from fixing padding, text size or display', (name) => {
    const { tokens } = states(name)

    expect(tokens.filter((token) => /^(p[xytblr]?-|text-(xs|sm|base|lg)|flex$|inline|block$)/.test(token))).toEqual([])
  })

  it.each(UTILITIES)('keeps the label of %s at AA contrast at rest and on hover', (name) => {
    const { restBackground, restText, hoverBackground, hoverText } = states(name)

    expect(contrast(restText, restBackground)).toBeGreaterThanOrEqual(MINIMUM_TEXT_CONTRAST)
    expect(contrast(hoverText, hoverBackground)).toBeGreaterThanOrEqual(MINIMUM_TEXT_CONTRAST)
  })

  it('darkens the primary button on hover and lights it with the HUD glow', () => {
    const { tokens, restBackground, hoverBackground } = states('btn-primary')

    expect(restBackground).toBe('cyan-600')
    expect(hoverBackground).toBe('cyan-800')
    expect(tokens.some((token) => token.includes('shadow-[0_0_12px_rgb(6_182_212/0.5)]'))).toBe(true)
  })

  it('puts dark text on the vivid success and warning fills', () => {
    expect(states('btn-success')).toMatchObject({ restBackground: 'emerald-500', restText: 'slate-950' })
    expect(states('btn-warning')).toMatchObject({ restBackground: 'amber-500', restText: 'slate-950' })
  })

  it('darkens the danger button to red-700 on hover', () => {
    expect(states('btn-danger').hoverBackground).toBe('red-700')
  })

  it('applies hover only to controls that are not disabled', () => {
    for (const name of UTILITIES) {
      const hoverTokens = utilityTokens(name).filter((token) => token.includes('hover:'))

      expect(hoverTokens.length).toBeGreaterThan(0)
      expect(hoverTokens.every((token) => token.startsWith('not-disabled:hover:'))).toBe(true)
    }
  })

  it('no longer ships the unused eve-button utility', () => {
    expect(stylesheet).not.toContain('@utility eve-button')
  })

  it('keeps the neighbouring eve-card utility', () => {
    expect(stylesheet).toContain('@utility eve-card')
  })
})
