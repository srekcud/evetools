import { LEGAL_LANGUAGES, LEGAL_SECTIONS, LegalCatalogError, buildLegalCatalog, legalCatalog } from '@/legal/legalCatalog'

const FRENCH_SECTIONS = ['legal-notice', 'privacy-policy', 'ccp-disclaimer']

function completeFiles(): Record<string, string> {
  return Object.fromEntries(LEGAL_LANGUAGES.flatMap(language => LEGAL_SECTIONS.map(section => [`./${language}/${section}.md`, `## ${language} ${section}\n\nText.`])))
}

describe('buildLegalCatalog', () => {
  it('reads one markdown source per section and language', () => {
    const catalog = buildLegalCatalog(completeFiles())

    expect(catalog.fr['privacy-policy']).toBe('## fr privacy-policy\n\nText.')
    expect(catalog.en['ccp-disclaimer']).toBe('## en ccp-disclaimer\n\nText.')
  })

  it('refuses a file that is not named ./<fr|en>/<section>.md', () => {
    expect(() => buildLegalCatalog({ ...completeFiles(), './de/legal-notice.md': '## x' })).toThrow(LegalCatalogError)
    expect(() => buildLegalCatalog({ ...completeFiles(), './fr/legal-notice/extra.md': '## x' })).toThrow(LegalCatalogError)
  })

  it('refuses a file of an unknown section', () => {
    expect(() => buildLegalCatalog({ ...completeFiles(), './fr/cookies.md': '## x' })).toThrow('unknown section cookies')
  })

  it.each(LEGAL_LANGUAGES.flatMap(language => LEGAL_SECTIONS.map(section => [language, section] as const)))('refuses a catalog without the %s version of %s', (language, section) => {
    const files = completeFiles()
    delete files[`./${language}/${section}.md`]

    expect(() => buildLegalCatalog(files)).toThrow(`${language} version of ${section}`)
  })
})

describe('the legal catalog of the app', () => {
  it('has the three sections in the order of the page', () => {
    expect([...LEGAL_SECTIONS]).toEqual(FRENCH_SECTIONS)
  })

  it('carries every section in French and in English, each starting with its level two heading', () => {
    for (const language of LEGAL_LANGUAGES) {
      for (const section of LEGAL_SECTIONS) {
        expect(legalCatalog[language][section]).toMatch(/^## \S/)
      }
    }
  })

  it('keeps the French and English versions on the same structure: the same number of subsections in each section', () => {
    const subsectionsOf = (source: string): number => (source.match(/^### /gm) ?? []).length

    for (const section of LEGAL_SECTIONS) {
      expect(subsectionsOf(legalCatalog.fr[section])).toBe(subsectionsOf(legalCatalog.en[section]))
    }
  })

  it('keeps the contacts and the supervisory authority of the English text in the French one', () => {
    const contact = 'infos@srekcud.be'

    expect(legalCatalog.fr['legal-notice']).toContain(contact)
    expect(legalCatalog.fr['privacy-policy']).toContain(contact)
    expect(legalCatalog.fr['privacy-policy']).toContain('https://www.autoriteprotectiondonnees.be')
    expect(legalCatalog.fr['legal-notice']).toContain('https://www.ovhcloud.com')
  })

  it('mentions the account deletion page in both languages', () => {
    expect(legalCatalog.fr['privacy-policy']).toContain('(/characters)')
    expect(legalCatalog.en['privacy-policy']).toContain('(/characters)')
  })
})
