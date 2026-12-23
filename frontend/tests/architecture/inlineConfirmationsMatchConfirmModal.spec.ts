import layoutsTab from '@/components/planetary/PiLayoutsTab.vue?raw'
import plannerTemplates from '@/components/planetary/PiPlannerTemplates.vue?raw'
import recurrencesPanel from '@/components/mining-operation/MiningOperationRecurrencesPanel.vue?raw'
import moonTaxStatements from '@/components/ledger/moon-tax/MoonTaxStatementsTable.vue?raw'

const DANGER_UTILITY = 'btn-danger'
const SECONDARY_UTILITY = 'btn-secondary'
const WARNING_COLOUR = /amber/

function tagContaining(source: string, marker: string, tagName: string): string {
  const tags = Array.from(source.matchAll(new RegExp(`<${tagName}\\b[^>]*>`, 'g')), match => match[0])
  const found = tags.find(tag => tag.includes(marker))
  if (found === undefined) throw new Error(`no <${tagName}> carries ${marker}`)
  return found
}

function buttonWithMarker(source: string, marker: string): string {
  const start = source.indexOf(marker)
  if (start === -1) throw new Error(`no ${marker}`)
  const open = source.lastIndexOf('<button', start)
  return source.slice(open, source.indexOf('>', start) + 1)
}

describe('inline confirmations kept for dense lists use the colours and wording of ConfirmModal', () => {
  it.each([
    ['PiLayoutsTab', layoutsTab, 'layout-delete-confirm', 'layout-delete-accept', 'layout-delete-cancel'],
    ['PiPlannerTemplates', plannerTemplates, 'template-confirm', 'template-confirm-accept', 'template-confirm-cancel'],
  ])('%s: the delete confirmation is red with a danger accept button and a secondary cancel button', (_name, source, wrapperTestId, acceptTestId, cancelTestId) => {
    expect(tagContaining(source, `data-testid="${wrapperTestId}"`, 'div')).not.toMatch(WARNING_COLOUR)
    expect(buttonWithMarker(source, `data-testid="${acceptTestId}"`)).toContain(DANGER_UTILITY)
    expect(buttonWithMarker(source, `data-testid="${acceptTestId}"`)).not.toMatch(WARNING_COLOUR)
    expect(buttonWithMarker(source, `data-testid="${cancelTestId}"`)).toContain(SECONDARY_UTILITY)
  })

  it('MiningOperationRecurrencesPanel: the stop confirmation message is not amber and the buttons use the danger and secondary utilities', () => {
    expect(recurrencesPanel).not.toMatch(/<span[^>]*amber[^>]*>\{\{ t\('miningOperation\.recurrence\.stopConfirm'\) \}\}/)
    expect(buttonWithMarker(recurrencesPanel, 'data-testid="confirm-stop-recurrence"')).toContain(DANGER_UTILITY)
    expect(buttonWithMarker(recurrencesPanel, "@click=\"pendingStopId = null\"")).toContain(SECONDARY_UTILITY)
  })

  it('MoonTaxStatementsTable: the cancel confirmation uses the danger utility and the keep button the secondary one', () => {
    expect(buttonWithMarker(moonTaxStatements, 'data-action="confirm-cancel"')).toContain(DANGER_UTILITY)
    expect(buttonWithMarker(moonTaxStatements, 'data-action="keep"')).toContain(SECONDARY_UTILITY)
  })
})
