import { flushPromises } from '@vue/test-utils'
import { provideBpcPricePopover, useBpcPricePopover } from '@/composables/useBpcPricePopover'
import { useScannerStore } from '@/stores/industry/scanner'
import { batchScanItem } from './batchScanFixtures'
import { mountComposable } from './mountComposable'

const FACTION_ITEM = batchScanItem({ typeId: 17841, isFactionBlueprint: true, bpcCostPerRun: 250_000 })

function mountPopover() {
  const mounted = mountComposable(() => provideBpcPricePopover())
  return { popover: mounted.result, wrapper: mounted.wrapper }
}

describe('useBpcPricePopover', () => {
  it('opens on the item with its current price, then closes when the same trigger is used again', () => {
    const { popover, wrapper } = mountPopover()

    popover.openPopover(new Event('click'), FACTION_ITEM)
    const opened = { typeId: popover.openTypeId.value, price: popover.priceInput.value }
    popover.openPopover(new Event('click'), FACTION_ITEM)

    expect({ opened, afterSecond: popover.openTypeId.value }).toEqual({ opened: { typeId: 17841, price: 250_000 }, afterSecond: null })
    wrapper.unmount()
  })

  it('closes on Escape and on a click outside any popover', () => {
    const { popover, wrapper } = mountPopover()
    popover.openPopover(new Event('click'), FACTION_ITEM)

    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    const afterEscape = popover.openTypeId.value
    popover.openPopover(new Event('click'), FACTION_ITEM)
    document.body.click()

    expect({ afterEscape, afterOutsideClick: popover.openTypeId.value }).toEqual({ afterEscape: null, afterOutsideClick: null })
    wrapper.unmount()
  })

  it('saves a positive price through the store and closes, and ignores a zero price', async () => {
    const { popover, wrapper } = mountPopover()
    const upsertBpcPrice = vi.fn(async () => undefined)
    useScannerStore().upsertBpcPrice = upsertBpcPrice
    popover.openPopover(new Event('click'), FACTION_ITEM)

    popover.priceInput.value = 0
    await popover.savePrice(FACTION_ITEM.typeId)
    const callsWithZero = upsertBpcPrice.mock.calls.length
    popover.priceInput.value = 300_000
    await popover.savePrice(FACTION_ITEM.typeId)
    await flushPromises()

    expect({ callsWithZero, calls: upsertBpcPrice.mock.calls, open: popover.openTypeId.value }).toEqual({ callsWithZero: 0, calls: [[17841, 300_000]], open: null })
    wrapper.unmount()
  })

  it('keeps the popover open and stops saving when the store rejects the price', async () => {
    const { popover, wrapper } = mountPopover()
    useScannerStore().upsertBpcPrice = vi.fn(async () => { throw new Error('rejected') })
    popover.openPopover(new Event('click'), FACTION_ITEM)

    await popover.savePrice(FACTION_ITEM.typeId)

    expect({ open: popover.openTypeId.value, saving: popover.saving.value }).toEqual({ open: 17841, saving: false })
    wrapper.unmount()
  })

  it('removes the price through the store and closes', async () => {
    const { popover, wrapper } = mountPopover()
    const deleteBpcPrice = vi.fn(async () => undefined)
    useScannerStore().deleteBpcPrice = deleteBpcPrice
    popover.openPopover(new Event('click'), FACTION_ITEM)

    await popover.removePrice(FACTION_ITEM.typeId)

    expect({ calls: deleteBpcPrice.mock.calls, open: popover.openTypeId.value }).toEqual({ calls: [[17841]], open: null })
    wrapper.unmount()
  })

  it('refuses to be used without a provider', () => {
    expect(() => mountComposable(() => useBpcPricePopover())).toThrow('provideBpcPricePopover')
  })
})
