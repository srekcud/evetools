import { relative, resolve } from 'node:path'
import { ESLint } from 'eslint'

const FRONTEND_ROOT = resolve(__dirname, '../..')
const RAW_TEXT_RULE = '@intlify/vue-i18n/no-raw-text'
const WARN_SEVERITY = 1
const LINT_TIMEOUT_MS = 60_000

const MODULE_COMPONENTS = [
  'appraisal/AppraisalResultsTable.vue',
  'market/OrderBookPanel.vue',
  'market/AlertsPanel.vue',
  'market/AlertFormModal.vue',
  'escalation/EscalationFilters.vue',
  'ledger/PveTab.vue',
  'ledger/MiningEntriesTable.vue',
  'planetary/PiColonyCard.vue',
  'planetary/PiProductionTable.vue',
  'industry/StructureConfig.vue',
  'industry/SkillsConfig.vue',
].map(file => `src/components/${file}`)

const ANY_VUE_FILE = 'src/views/Legal.vue'

function severityOf(setting: unknown): unknown {
  return Array.isArray(setting) ? setting[0] : setting
}

describe('raw text in the module components', () => {
  it('leaves no raw text warning in the eleven module components', async () => {
    const eslint = new ESLint({ cwd: FRONTEND_ROOT })

    const results = await eslint.lintFiles(MODULE_COMPONENTS)

    const rawTexts = results.flatMap(result => result.messages
      .filter(message => message.ruleId === RAW_TEXT_RULE)
      .map(message => `${relative(FRONTEND_ROOT, result.filePath)}:${message.line} ${message.message}`))
    expect(results).toHaveLength(MODULE_COMPONENTS.length)
    expect(rawTexts).toEqual([])
  }, LINT_TIMEOUT_MS)

  it('reports raw text as a warning, never as an error, on any vue file', async () => {
    const eslint = new ESLint({ cwd: FRONTEND_ROOT })

    const config = await eslint.calculateConfigForFile(ANY_VUE_FILE)

    expect(severityOf(config.rules?.[RAW_TEXT_RULE])).toBe(WARN_SEVERITY)
  }, LINT_TIMEOUT_MS)
})
