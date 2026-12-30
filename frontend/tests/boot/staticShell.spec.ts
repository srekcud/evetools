import { readFileSync } from 'node:fs'
import { join, resolve } from 'node:path'

const ROOT = resolve(__dirname, '../..')
const indexSource = readFileSync(join(ROOT, 'index.html'), 'utf8')
const indexPage = new DOMParser().parseFromString(indexSource, 'text/html')
const SESSION_GATE = /localStorage\.getItem\('jwt_token'\)/
const SHELL_ATTRIBUTE = 'data-boot-shell'

describe('static shell in index.html', () => {
  it('draws the sidebar brand and the header bar next to the empty app root', () => {
    const shell = indexPage.getElementById('boot-shell')

    expect(shell?.parentElement).toBe(indexPage.body)
    expect(shell?.getAttribute('aria-hidden')).toBe('true')
    expect(shell?.querySelector('aside .boot-brand')?.textContent).toContain('EVE')
    expect(shell?.querySelector('.boot-main .boot-header')).not.toBeNull()
    expect(indexPage.getElementById('app')?.children.length).toBe(0)
  })

  it('shows the shell only when the page marks a stored session', () => {
    const style = Array.from(indexPage.querySelectorAll('style')).map(element => element.textContent).join('\n')

    expect(style).toMatch(/#boot-shell\s*\{\s*display:\s*none/)
    expect(style).toContain(`html[${SHELL_ATTRIBUTE}] #boot-shell { display: flex; }`)
  })

  it('marks the page from the stored token and skips the sign-in and public pages', () => {
    const script = Array.from(indexPage.querySelectorAll('head script')).map(element => element.textContent).join('\n')

    expect(script).toMatch(SESSION_GATE)
    expect(script).toContain(SHELL_ATTRIBUTE)
    for (const publicPath of ['login', 'auth', 'legal', 'help', 'appraisal\\/shared', 'shopping-list\\/shared']) {
      expect(script).toContain(publicPath)
    }
  })

  it('hides the sidebar below the wide breakpoint like the main layout', () => {
    expect(indexSource).toContain('@media (min-width: 1024px) { #boot-shell aside { display: flex; } }')
  })
})
