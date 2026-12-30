import * as helpCatalogModule from '@/help/helpCatalog'
import { buildHelpCatalog, buildLanguageCatalog, HELP_SECTIONS, HelpCatalogError, loadLanguageCatalog } from '@/help/helpCatalog'
import { fullHelpCatalog as helpCatalog } from './fullHelpCatalog'

const MATCHING_PAGES = {
  './fr/playbooks/a.md': '# Titre A',
  './en/playbooks/a.md': '# Title A',
}

function catalogErrorOf(files: Record<string, string>): unknown {
  try {
    buildHelpCatalog(files)
  } catch (error) {
    return error
  }
  return undefined
}

function expectCatalogError(files: Record<string, string>, expectedMessagePart: string): void {
  const error = catalogErrorOf(files)

  expect(error).toBeInstanceOf(HelpCatalogError)
  expect((error as Error).message).toContain(expectedMessagePart)
}

function pageKeys(pages: { section: string, slug: string }[]): string[] {
  return pages.map(page => `${page.section}/${page.slug}`).sort()
}

describe('help catalog', () => {
  it('lists the pages of each language under their section and leaves the other sections empty', () => {
    const catalog = buildHelpCatalog(MATCHING_PAGES)

    expect(catalog.fr.playbooks).toEqual([{ section: 'playbooks', slug: 'a', title: 'Titre A', source: '# Titre A' }])
    expect(catalog.en.playbooks).toEqual([{ section: 'playbooks', slug: 'a', title: 'Title A', source: '# Title A' }])
    for (const section of HELP_SECTIONS.filter(name => name !== 'playbooks')) {
      expect(catalog.fr[section], `fr ${section}`).toEqual([])
      expect(catalog.en[section], `en ${section}`).toEqual([])
    }
  })

  it.each([
    ['French page without its English counterpart', { './fr/faq/q.md': '# Question' }, 'faq/q'],
    ['English page without its French counterpart', { './en/limits/x.md': '# Limit' }, 'limits/x'],
  ])('rejects an %s', (_case, orphanPage, expectedMessagePart) => {
    expectCatalogError({ ...MATCHING_PAGES, ...orphanPage }, expectedMessagePart)
  })

  it('rejects a section missing from the help sections, in both languages', () => {
    expectCatalogError({
      ...MATCHING_PAGES,
      './fr/unknown/a.md': '# Titre A',
      './en/unknown/a.md': '# Title A',
    }, 'unknown')
  })

  it('rejects a file without a level one title and names that file', () => {
    expectCatalogError({
      './fr/faq/q.md': 'texte sans titre',
      './en/faq/q.md': '# Question',
    }, './fr/faq/q.md')
  })

  it('rejects a file whose path is not language, section and slug, and names that file', () => {
    const malformedPaths = ['./fr/playbooks.md', './de/playbooks/a.md', 'fr/playbooks/a.md', './fr/playbooks/sub/a.md']

    for (const malformedPath of malformedPaths) {
      expectCatalogError({ ...MATCHING_PAGES, [malformedPath]: '# Titre' }, malformedPath)
    }
  })

  it('holds the same section and slug pages in French and English for the real help files', () => {
    const frenchKeys = pageKeys(HELP_SECTIONS.flatMap(section => helpCatalog.fr[section]))
    const englishKeys = pageKeys(HELP_SECTIONS.flatMap(section => helpCatalog.en[section]))

    expect(frenchKeys).toContain('playbooks/industry-structures')
    expect(frenchKeys).toEqual(englishKeys)
    expect(helpCatalog.fr.playbooks.find(page => page.slug === 'industry-structures')?.title).toBe('Configurer ses structures industrielles')
    expect(helpCatalog.en.playbooks.find(page => page.slug === 'industry-structures')?.title).toBe('Configuring your industry structures')
  })

  it('builds the catalog of one language from its own files', () => {
    const catalog = buildLanguageCatalog('fr', { './fr/faq/q.md': '# Question', './fr/limits/x.md': '# Limite' })

    expect(catalog.faq).toEqual([{ section: 'faq', slug: 'q', title: 'Question', source: '# Question' }])
    expect(catalog.limits.map(page => page.slug)).toEqual(['x'])
    expect(catalog.playbooks).toEqual([])
  })

  it('rejects a file of another language in the catalog of one language and names that file', () => {
    expect(() => buildLanguageCatalog('fr', { './fr/faq/q.md': '# Question', './en/faq/q.md': '# Question' })).toThrow('./en/faq/q.md')
  })

  it.each(['fr', 'en'] as const)('loads only the pages of %s from the real help files', async language => {
    const catalog = await loadLanguageCatalog(language)

    const sources = HELP_SECTIONS.flatMap(section => catalog[section].map(page => page.source))
    expect(sources.length).toBeGreaterThan(0)
    expect(sources).toEqual(HELP_SECTIONS.flatMap(section => helpCatalog[language][section].map(page => page.source)))
    expect(sources).not.toEqual(HELP_SECTIONS.flatMap(section => helpCatalog[language === 'fr' ? 'en' : 'fr'][section].map(page => page.source)))
  })

  it('exposes no catalog holding both languages loaded at once', () => {
    expect('helpCatalog' in helpCatalogModule).toBe(false)
  })
})
