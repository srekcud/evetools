import { readdirSync, readFileSync } from 'node:fs'
import { join, resolve } from 'node:path'

const ROOT = resolve(__dirname, '../..')
const DETACHABLE_WINDOW_FILE = /Companion/

const vueFiles = (readdirSync(join(ROOT, 'src'), { recursive: true }) as string[])
  .filter(file => file.endsWith('.vue') && !DETACHABLE_WINDOW_FILE.test(file))

const imageTags = vueFiles.flatMap((file) => {
  const template = readFileSync(join(ROOT, 'src', file), 'utf8')
  return (template.match(/<img\b(?:[^>"']|"[^"]*"|'[^']*')*>/g) ?? []).map(tag => ({ file, tag }))
})

const indexPage = new DOMParser().parseFromString(readFileSync(join(ROOT, 'index.html'), 'utf8'), 'text/html')

describe('images and fonts', () => {
  it('loads every image lazily, outside the detachable windows', () => {
    expect(imageTags.length).toBeGreaterThan(0)
    expect(imageTags.filter(({ tag }) => !tag.includes('loading="lazy"') || !tag.includes('decoding="async"')).map(({ file }) => file)).toEqual([])
  })

  it.each(['/fonts/rajdhani-400-latin.woff2', '/fonts/share-tech-mono-400-latin.woff2'])('preloads %s', (href) => {
    const link = indexPage.querySelector(`link[rel="preload"][href="${href}"]`)

    expect(link?.getAttribute('as')).toBe('font')
    expect(link?.hasAttribute('crossorigin')).toBe(true)
  })

  it('connects early to the EVE image server', () => {
    expect(indexPage.querySelector('link[rel="preconnect"][href="https://images.evetech.net"]')).not.toBeNull()
  })
})
