import { renderHelpMarkdown } from '@/help/renderHelpMarkdown'

function anchorIdsOf(html: string): string[] {
  return [...html.matchAll(/id="([^"]+)"/g)].map(match => match[1])
}

describe('renderHelpMarkdown', () => {
  it.each([
    ['removes accents and lowercases', '# Ajouter une structure', '<h1 id="ajouter-une-structure">'],
    ['collapses punctuation into single dashes and trims the edges', '## Prix & marché (Jita)', '<h2 id="prix-marche-jita">'],
    ['falls back to section when nothing alphanumeric remains', '### ???', '<h3 id="section">'],
  ])('gives the heading an anchor that %s', (_case, source, expectedOpeningTag) => {
    expect(renderHelpMarkdown(source)).toContain(expectedOpeningTag)
  })

  it('numbers the anchors of repeated headings in the same page', () => {
    const html = renderHelpMarkdown('## Notes\n\ntexte\n\n## Notes\n\ntexte\n\n## Notes')

    expect(anchorIdsOf(html)).toEqual(['notes', 'notes-2', 'notes-3'])
  })

  it('renders a GFM table as an HTML table', () => {
    const html = renderHelpMarkdown('| a | b |\n|---|---|\n| 1 | 2 |')

    expect(html).toContain('<table>')
  })

  it('lowers every heading by the requested offset and keeps the anchors, so a page already under a level one heading has only one', () => {
    const html = renderHelpMarkdown('# Title\n\n## Part\n\n### Detail', 1)

    expect(html).toContain('<h2 id="title">Title</h2>')
    expect(html).toContain('<h3 id="part">Part</h3>')
    expect(html).toContain('<h4 id="detail">Detail</h4>')
    expect(html).not.toContain('<h1')
  })

  it('never goes below the level six heading', () => {
    expect(renderHelpMarkdown('###### Deepest', 2)).toContain('<h6 id="deepest">Deepest</h6>')
  })

  it('leaves the headings alone without an offset', () => {
    expect(renderHelpMarkdown('# Title')).toContain('<h1 id="title">Title</h1>')
  })
})
