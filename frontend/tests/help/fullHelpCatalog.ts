import { HELP_LANGUAGES, loadLanguageCatalog, type HelpCatalog } from '@/help/helpCatalog'

const [french, english] = await Promise.all(HELP_LANGUAGES.map(loadLanguageCatalog))

export const fullHelpCatalog: HelpCatalog = { fr: french, en: english }
