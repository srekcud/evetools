export const LEGAL_SECTIONS = ['legal-notice', 'privacy-policy', 'ccp-disclaimer'] as const
export const LEGAL_LANGUAGES = ['fr', 'en'] as const

export type LegalSection = (typeof LEGAL_SECTIONS)[number]
export type LegalLanguage = (typeof LEGAL_LANGUAGES)[number]
export type LegalCatalog = Record<LegalLanguage, Record<LegalSection, string>>

export class LegalCatalogError extends Error {}

const LEGAL_FILE_PATH = /^\.\/(fr|en)\/([^/]+)\.md$/

function isLegalSection(name: string): name is LegalSection {
  return (LEGAL_SECTIONS as readonly string[]).includes(name)
}

export function buildLegalCatalog(files: Record<string, string>): LegalCatalog {
  const sources = new Map<string, string>()
  for (const [path, source] of Object.entries(files)) {
    const pathMatch = LEGAL_FILE_PATH.exec(path)
    if (pathMatch === null) {
      throw new LegalCatalogError(`Legal file ${path} must be named ./<fr|en>/<section>.md`)
    }
    const [, language, section] = pathMatch
    if (!isLegalSection(section)) {
      throw new LegalCatalogError(`Legal file ${path} is of the unknown section ${section}`)
    }
    sources.set(`${language}/${section}`, source)
  }

  const sourceOf = (language: LegalLanguage, section: LegalSection): string => {
    const source = sources.get(`${language}/${section}`)
    if (source === undefined) {
      throw new LegalCatalogError(`The ${language} version of ${section} is missing`)
    }
    return source
  }
  const sectionsOf = (language: LegalLanguage): Record<LegalSection, string> => ({
    'legal-notice': sourceOf(language, 'legal-notice'),
    'privacy-policy': sourceOf(language, 'privacy-policy'),
    'ccp-disclaimer': sourceOf(language, 'ccp-disclaimer'),
  })
  return { fr: sectionsOf('fr'), en: sectionsOf('en') }
}

export const legalCatalog: LegalCatalog = buildLegalCatalog(
  import.meta.glob<string>('./{fr,en}/*.md', { query: '?raw', import: 'default', eager: true }),
)
