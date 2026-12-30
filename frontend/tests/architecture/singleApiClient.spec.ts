import * as api from '@/services/api'

const sources = import.meta.glob('../../src/**/*.{ts,vue}', { query: '?raw', import: 'default', eager: true }) as Record<string, string>

const RAW_FETCH_CALL = /(?<![.\w])fetch\(/

const JUSTIFIED_RAW_FETCH = [
  'src/services/api.ts',
  'src/services/pendingReads.ts',
  'src/stores/sync.ts',
  'src/views/SharedShoppingList.vue',
  'src/views/Login.vue',
  'src/layouts/MainLayout.vue',
  'src/composables/useEsiStatus.ts',
]

function sourceFiles(): [string, string][] {
  return Object.entries(sources).map(([file, content]) => [file.replace('../../', ''), content])
}

describe('single API client', () => {
  it('no longer exposes a second authenticated fetch', () => {
    expect(Object.keys(api)).not.toContain('authFetch')
  })

  it('is the only way a source file other than the justified ones reaches the network', () => {
    const offenders = sourceFiles()
      .filter(([file, content]) => RAW_FETCH_CALL.test(content) && !JUSTIFIED_RAW_FETCH.includes(file))
      .map(([file]) => file)

    expect(offenders).toEqual([])
  })

  it('never names authFetch in a source file', () => {
    const offenders = sourceFiles().filter(([, content]) => content.includes('authFetch')).map(([file]) => file)

    expect(offenders).toEqual([])
  })
})
