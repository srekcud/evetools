import { createPinia, setActivePinia } from 'pinia'
import { usePiCompanionChecksStore } from '@/stores/planetaryCompanionChecks'
import { assignStockTransfers, summarizeCompanion } from '@/utils/planetaryCompanion'
import { planStockTransfers } from '@/utils/planetarySupply'
import { ALPHA, HOLD, X, Y, referenceHolders, transferLaunchpads } from '../planetarySupplyTransferFixtures'

const CHECKS_STORAGE_KEY = 'piCompanionChecks'
const FOUR_DAYS = 4
const FIVE_DAYS = 5

function assignmentAt(days: number) {
  return assignStockTransfers(planStockTransfers(transferLaunchpads(), days, referenceHolders()))
}

function holdToAlphaLines(days: number) {
  return assignmentAt(days).donors
    .filter(donor => donor.characterId === HOLD.characterId)
    .flatMap(donor => donor.recipients)
    .filter(recipient => recipient.characterId === ALPHA.characterId)
    .flatMap(recipient => recipient.lines)
}

function storedKeys(): unknown {
  return JSON.parse(localStorage.getItem(CHECKS_STORAGE_KEY) ?? 'null')
}

beforeEach(() => {
  setActivePinia(createPinia())
})

describe('pi companion checks', () => {
  it('forgets the check of a transfer line whose quantity changed with the duration and keeps the one that did not (A5)', () => {
    const checks = usePiCompanionChecksStore()
    const atFourDays = holdToAlphaLines(FOUR_DAYS)
    const atFiveDays = holdToAlphaLines(FIVE_DAYS)
    expect(atFourDays.map(line => [line.typeId, line.quantity])).toEqual([[X, 900], [Y, 100]])
    expect(atFiveDays.map(line => [line.typeId, line.quantity])).toEqual([[X, 1200], [Y, 100]])
    atFourDays.forEach(line => checks.toggle(line.checkKey))
    expect(atFourDays.map(line => checks.isChecked(line.checkKey))).toEqual([true, true])

    checks.retain(assignmentAt(FIVE_DAYS).donors.flatMap(donor => donor.recipients.flatMap(recipient => recipient.lines.map(line => line.checkKey))))

    expect(atFourDays.map(line => checks.isChecked(line.checkKey))).toEqual([false, true])
    expect(atFiveDays.map(line => checks.isChecked(line.checkKey))).toEqual([false, true])
    expect(storedKeys()).toEqual([atFourDays[1].checkKey])
    expect(summarizeCompanion(assignmentAt(FIVE_DAYS), [], checks.checkedKeys)).toMatchObject({ transfersTotal: 3, transfersDone: 1 })
  })

  it('writes the checked keys as a JSON array under piCompanionChecks and reads them back in a new Pinia', () => {
    const checks = usePiCompanionChecksStore()
    checks.toggle('transfer-key')
    checks.toggle('card-key')

    expect(storedKeys()).toEqual(['transfer-key', 'card-key'])

    setActivePinia(createPinia())
    const reloaded = usePiCompanionChecksStore()
    expect([reloaded.isChecked('transfer-key'), reloaded.isChecked('card-key'), reloaded.isChecked('other-key')]).toEqual([true, true, false])
    reloaded.toggle('transfer-key')
    expect([reloaded.isChecked('transfer-key'), storedKeys()]).toEqual([false, ['card-key']])
  })

  it('keeps the checks for the session without error when the browser refuses its storage (A8)', () => {
    const refusedRead = vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => { throw new DOMException('denied', 'SecurityError') })
    const refusedWrite = vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => { throw new DOMException('denied', 'SecurityError') })

    try {
      const checks = usePiCompanionChecksStore()
      expect(() => checks.toggle('transfer-key')).not.toThrow()
      expect(checks.isChecked('transfer-key')).toBe(true)
      expect(() => checks.retain(['transfer-key'])).not.toThrow()
      expect(checks.isChecked('transfer-key')).toBe(true)
      checks.toggle('transfer-key')
      expect(checks.isChecked('transfer-key')).toBe(false)
    } finally {
      refusedRead.mockRestore()
      refusedWrite.mockRestore()
    }
    expect(localStorage.getItem(CHECKS_STORAGE_KEY)).toBeNull()
  })
})
