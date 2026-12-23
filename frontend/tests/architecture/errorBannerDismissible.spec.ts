const sources = import.meta.glob('../../src/**/*.vue', { query: '?raw', import: 'default', eager: true }) as Record<string, string>

const ERROR_BANNER_TAG = /<ErrorBanner\b[\s\S]*?\/>/g

function errorBannerTags(): Array<{ file: string; tag: string }> {
  return Object.entries(sources).flatMap(([file, content]) =>
    Array.from(content.matchAll(ERROR_BANNER_TAG), match => ({ file: file.replace('../../', ''), tag: match[0] })),
  )
}

describe('ErrorBanner call sites', () => {
  it('declare dismissible on every banner that listens to dismiss', () => {
    const tags = errorBannerTags()
    const listening = tags.filter(({ tag }) => tag.includes('@dismiss'))

    expect(tags.length).toBeGreaterThan(30)
    expect(listening.length).toBeGreaterThan(10)
    expect(listening.filter(({ tag }) => !/\bdismissible\b/.test(tag)).map(({ file }) => file)).toEqual([])
  })
})
