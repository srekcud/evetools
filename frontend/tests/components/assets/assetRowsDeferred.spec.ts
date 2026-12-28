import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

const sourceOf = (path: string) => readFileSync(resolve(__dirname, '../../../src', path), 'utf8')

describe('long asset lists', () => {
  it('lets the browser skip the drawing of off-screen rows', () => {
    expect(sourceOf('style.css')).toMatch(/@utility deferred-row \{[^}]*content-visibility: auto;[^}]*contain-intrinsic-size: auto/)
  })

  it.each(['components/assets/AssetTypeView.vue', 'components/assets/AssetLocationGroup.vue'])('marks the rows of %s', (path) => {
    expect(sourceOf(path)).toContain('deferred-row')
  })
})
