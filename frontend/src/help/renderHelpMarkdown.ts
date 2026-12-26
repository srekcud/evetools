import { Marked } from 'marked'

const FALLBACK_ANCHOR = 'section'
const DEEPEST_HEADING_LEVEL = 6

function anchorOf(headingText: string): string {
  const anchor = headingText
    .normalize('NFD')
    .replace(/\p{Diacritic}/gu, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
  return anchor === '' ? FALLBACK_ANCHOR : anchor
}

export function renderHelpMarkdown(source: string, headingOffset = 0): string {
  const anchorCounts = new Map<string, number>()
  const marked = new Marked({
    gfm: true,
    renderer: {
      heading({ tokens, depth, text }) {
        const baseAnchor = anchorOf(text)
        const occurrence = (anchorCounts.get(baseAnchor) ?? 0) + 1
        anchorCounts.set(baseAnchor, occurrence)
        const id = occurrence === 1 ? baseAnchor : `${baseAnchor}-${occurrence}`
        const level = Math.min(depth + headingOffset, DEEPEST_HEADING_LEVEL)
        return `<h${level} id="${id}">${this.parser.parseInline(tokens)}</h${level}>\n`
      },
    },
  })
  return marked.parse(source, { async: false })
}
