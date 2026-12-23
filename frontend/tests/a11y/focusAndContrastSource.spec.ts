import { readFileSync, readdirSync, statSync } from 'node:fs'
import { join, relative, resolve } from 'node:path'

const SOURCE_ROOT = resolve(__dirname, '../../src')
const FOCUS_OUTLINE_REMOVALS = ['focus:outline-none', 'focus:outline-hidden', 'outline-none', 'outline-hidden']
const FOCUS_REPLACEMENT = /^(focus-visible:ring|focus:ring|focus-within:outline|focus-within:ring|has-\[:focus-visible\]:ring|focus-visible:outline-(?!none|hidden))/
const TRANSLUCENT_TEXT = /^(?:[\w-]+:)*text-(?:red|emerald)-400\/\d+$/
const TRANSLUCENT_BODY_TEXT = /^(?:[\w-]+:)*text-eve-text\/\d+$/
const DIMMING_OPACITY = /^opacity-(30|40|50|60|70)$/
const DIMMED_CONTENT_FILES = ['components/industry/BatchScanTab.vue', 'components/planetary/PiProductionTable.vue']
const NON_TEXT_FIELD_TYPES = /type="(checkbox|radio|range)"/

interface SourceFile {
  path: string
  content: string
}

function vueFiles(directory: string): string[] {
  return readdirSync(directory).flatMap((entry) => {
    const path = join(directory, entry)
    if (statSync(path).isDirectory()) return vueFiles(path)
    return path.endsWith('.vue') ? [path] : []
  })
}

const sources: SourceFile[] = vueFiles(SOURCE_ROOT).map((path) => ({
  path: relative(SOURCE_ROOT, path),
  content: readFileSync(path, 'utf8'),
}))

function tokensOf(line: string): string[] {
  return line.split(/[\s'",`[\]]+/).filter(Boolean)
}

function offending(predicate: (tokens: string[], line: string) => boolean, files: SourceFile[] = sources): string[] {
  return files.flatMap(({ path, content }) =>
    content
      .split('\n')
      .map((line, index) => ({ line, location: `${path}:${index + 1}` }))
      .filter(({ line }) => predicate(tokensOf(line), line))
      .map(({ location }) => location),
  )
}

function fieldTags(content: string): string[] {
  const tags: string[] = []
  const opening = /<(input|select|textarea)\b/g
  let match: RegExpExecArray | null
  while ((match = opening.exec(content)) !== null) {
    let quote = ''
    let end = match.index
    for (; end < content.length; end++) {
      const character = content[end]
      if (quote) {
        if (character === quote) quote = ''
      } else if (character === '"' || character === "'") {
        quote = character
      } else if (character === '>') {
        break
      }
    }
    tags.push(content.slice(match.index, end + 1))
  }
  return tags
}

describe('focus outline removal', () => {
  it('never removes the outline without a visible replacement on the same line', () => {
    const found = offending(
      (tokens) =>
        tokens.some((token) => FOCUS_OUTLINE_REMOVALS.includes(token)) &&
        !tokens.some((token) => FOCUS_REPLACEMENT.test(token)),
    )

    expect(found).toEqual([])
  })

  it('never fades the focus border of a field to a translucent colour', () => {
    const found = offending((tokens) => tokens.some((token) => /^focus(-within)?:border-[a-z]+-\d+\/\d+$/.test(token)))

    expect(found).toEqual([])
  })
})

describe('controls revealed on hover', () => {
  it('stay revealed by keyboard focus', () => {
    const found = offending(
      (tokens) =>
        tokens.includes('opacity-0') &&
        tokens.some((token) => /^group-hover(\/[\w-]+)?:opacity-100$/.test(token)) &&
        !tokens.some((token) => token === 'focus-visible:opacity-100' || /^group-focus-within(\/[\w-]+)?:opacity-100$/.test(token)),
    )

    expect(found).toEqual([])
  })
})

describe('text fields', () => {
  it('draw their border with the field token, not slate-700', () => {
    const found = sources.flatMap(({ path, content }) =>
      fieldTags(content)
        .filter((tag) => !NON_TEXT_FIELD_TYPES.test(tag))
        .filter((tag) => tokensOf(tag).some((token) => /^border-slate-700(\/\d+)?$/.test(token)))
        .map((tag) => `${path}: ${tag.slice(0, 80).replace(/\s+/g, ' ')}`),
    )

    expect(found).toEqual([])
  })
})

describe('text contrast', () => {
  it('has no translucent red or emerald text', () => {
    expect(offending((tokens) => tokens.some((token) => TRANSLUCENT_TEXT.test(token)))).toEqual([])
  })

  it('has no translucent eve-text on the login page or elsewhere', () => {
    expect(offending((tokens) => tokens.some((token) => TRANSLUCENT_BODY_TEXT.test(token)))).toEqual([])
  })

  it('keeps text-slate-600 for aria-hidden separators only', () => {
    const found = offending(
      (tokens, line) =>
        tokens.some((token) => /(^|:)text-slate-600$/.test(token) && !token.startsWith('disabled:')) && !line.includes('aria-hidden'),
    )

    expect(found).toEqual([])
  })

  it('never sets slate-400 text on a slate-700 background', () => {
    const found = offending((tokens) => tokens.includes('bg-slate-700') && tokens.includes('text-slate-400'))

    expect(found).toEqual([])
  })

  it('does not dim active content with opacity in the audited tables', () => {
    const files = sources.filter(({ path }) => DIMMED_CONTENT_FILES.includes(path))

    expect(files).toHaveLength(DIMMED_CONTENT_FILES.length)
    expect(offending((tokens) => tokens.some((token) => DIMMING_OPACITY.test(token)), files)).toEqual([])
  })

  it('writes the appraisal Sell and Buy labels at 12px in cyan-400 and amber-400', () => {
    const table = sources.find(({ path }) => path === 'components/appraisal/AppraisalResultsTable.vue')!

    expect(table.content).not.toContain('text-[9px]')
    expect(table.content).not.toMatch(/text-(cyan|amber)-700/)
    expect(table.content).toMatch(/class="text-xs[^"]*text-cyan-400[^"]*">Sell</)
    expect(table.content).toMatch(/class="text-xs[^"]*text-amber-400[^"]*">Buy</)
  })
})
