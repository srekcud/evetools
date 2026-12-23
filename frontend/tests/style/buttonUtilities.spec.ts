import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

const stylesheet = readFileSync(resolve(__dirname, '../../src/style.css'), 'utf8')

const FOCUS_RING_PREFIX = 'focus-visible:outline'
const UTILITIES = ['btn-primary', 'btn-secondary', 'btn-danger', 'btn-ghost', 'btn-success', 'btn-warning'] as const

const ORIGINAL_LOOK: Record<(typeof UTILITIES)[number], string[]> = {
  'btn-primary': ['rounded-lg', 'bg-cyan-600', 'hover:bg-cyan-500', 'text-white', 'font-medium', 'transition-all'],
  'btn-secondary': ['rounded-lg', 'bg-slate-700', 'hover:bg-slate-600', 'text-slate-200', 'font-medium', 'transition-all'],
  'btn-danger': ['rounded-lg', 'bg-red-600', 'hover:bg-red-500', 'text-white', 'font-medium', 'transition-all'],
  'btn-ghost': ['rounded-lg', 'text-slate-400', 'hover:bg-slate-800', 'hover:text-slate-200', 'transition-colors'],
  'btn-success': ['rounded-lg', 'bg-emerald-600', 'hover:bg-emerald-500', 'text-white', 'font-medium', 'transition-all'],
  'btn-warning': ['rounded-lg', 'bg-amber-600', 'hover:bg-amber-500', 'text-white', 'font-medium', 'transition-all'],
}

function utilityTokens(name: string): string[] {
  const match = stylesheet.match(new RegExp(`@utility ${name} \\{([^}]*)\\}`))
  if (!match) throw new Error(`No @utility ${name} in style.css`)
  return match[1].replace(/@apply/g, ' ').replace(/;/g, ' ').split(/\s+/).filter(Boolean)
}

function visualTokens(name: string): string[] {
  return utilityTokens(name).filter((token) => !token.startsWith(FOCUS_RING_PREFIX))
}

describe('button utilities in style.css', () => {
  it.each(UTILITIES)('renders %s with the original hand-written button classes', (name) => {
    expect(visualTokens(name).sort()).toEqual([...ORIGINAL_LOOK[name]].sort())
  })

  it.each(UTILITIES)('keeps a keyboard focus ring on %s', (name) => {
    expect(utilityTokens(name).some((token) => token.startsWith(FOCUS_RING_PREFIX))).toBe(true)
  })

  it.each(UTILITIES)('adds no HUD shape, typography, border, glow or disabled style to %s', (name) => {
    const tokens = visualTokens(name)

    expect(tokens.filter((token) => /^(rounded-sm|border|font-display|uppercase|tracking-|shadow|disabled:|not-disabled:)/.test(token))).toEqual([])
  })

  it.each(UTILITIES)('keeps %s from fixing padding, text size or display', (name) => {
    expect(utilityTokens(name).filter((token) => /^(p[xytblr]?-|text-(xs|sm|base|lg)|flex$|inline|block$)/.test(token))).toEqual([])
  })

  it('no longer ships the unused eve-button utility', () => {
    expect(stylesheet).not.toContain('@utility eve-button')
  })

  it('keeps the neighbouring eve-card utility', () => {
    expect(stylesheet).toContain('@utility eve-card')
  })
})
