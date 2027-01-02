import { HELP_LANGUAGES, type HelpLanguage } from '@/help/helpCatalog'
import { fullHelpCatalog as helpCatalog } from './fullHelpCatalog'

const FITTINGS_SCOPE = 'esi-fittings.read_fittings.v1'

function scopeRows(language: HelpLanguage): string[] {
  return helpCatalog[language].data
    .filter(page => page.slug === 'esi-scopes')
    .flatMap(page => page.source.split('\n'))
    .filter(line => line.startsWith('| `'))
}

function announcedScopeCount(language: HelpLanguage, section: 'faq' | 'playbooks', slug: string): number {
  const page = helpCatalog[language][section].find(candidate => candidate.slug === slug)
  const match = /(\d+) scopes/.exec(page?.source ?? '')
  if (match === null) throw new Error(`${language}/${section}/${slug} announces no scope count`)
  return Number(match[1])
}

describe('ESI scopes in the help', () => {
  it.each(HELP_LANGUAGES)('lists the saved fittings scope in the scopes table in %s', (language) => {
    expect(scopeRows(language).some(row => row.startsWith(`| \`${FITTINGS_SCOPE}\``))).toBe(true)
  })

  it.each(HELP_LANGUAGES)('announces in the FAQ and in the first steps as many scopes as the table lists in %s', (language) => {
    const tableCount = scopeRows(language).length

    expect(announcedScopeCount(language, 'faq', 'account-and-characters')).toBe(tableCount)
    expect(announcedScopeCount(language, 'playbooks', 'first-steps')).toBe(tableCount)
  })
})
