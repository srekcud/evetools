import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import AppraisalActions from '@/components/appraisal/AppraisalActions.vue'
import type { MergedItem } from '@/components/appraisal/AppraisalResultsTable.vue'
import { useToast } from '@/composables/useToast'
import { deferred } from '../../deferred'
import { present } from '../../present'

const COPY_REFUSED = 'The clipboard refused the copy: select the text and copy it by hand.'

function mergedItem(overrides: Partial<MergedItem>): MergedItem {
  return {
    typeId: 34,
    typeName: 'Tritanium',
    quantity: 100,
    volume: 0.01,
    totalVolume: 1,
    sellPrice: null,
    sellPriceWeighted: null,
    sellTotal: null,
    sellTotalWeighted: null,
    sellCoverage: null,
    buyPrice: null,
    buyPriceWeighted: null,
    buyTotal: null,
    buyTotalWeighted: null,
    buyCoverage: null,
    avgDailyVolume: null,
    jitaWithImport: null,
    structureTotal: null,
    structureCoverage: null,
    structureCoverageQty: null,
    bestLocation: 'jita',
    ...overrides,
  }
}

function mountActions() {
  return mount(AppraisalActions, {
    props: {
      mergedItems: [mergedItem({})],
      hasStructureResults: true,
      shortStructureName: 'Keepstar',
      jitaItemCount: 1,
      structureItemCount: 0,
      isSharing: false,
      shareUrl: null,
    },
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })] },
  })
}

function copyTableButton(wrapper: ReturnType<typeof mountActions>) {
  return present(wrapper.findAll('button').find(button => button.text() === en.appraisal.copyTable))
}

function shownToasts() {
  return useToast().toasts.value.map(({ message, type }) => ({ message, type }))
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  useToast().toasts.value = []
})

afterEach(() => {
  useToast().toasts.value = []
})

describe('AppraisalActions copy buttons', () => {
  it('shows the copied state and a success toast once the clipboard write resolved', async () => {
    Object.defineProperty(navigator, 'clipboard', { value: { writeText: vi.fn(async () => undefined) }, configurable: true })
    const wrapper = mountActions()

    await copyTableButton(wrapper).trigger('click')
    await flushPromises()

    expect({
      label: wrapper.findAll('button').map(button => button.text()).includes(en.shopping.copied),
      toasts: shownToasts(),
    }).toEqual({ label: true, toasts: [{ message: en.shopping.copied, type: 'success' }] })
  })

  it('shows no copied state before the write resolved', async () => {
    const write = deferred<void>()
    Object.defineProperty(navigator, 'clipboard', { value: { writeText: vi.fn(() => write.promise) }, configurable: true })
    const wrapper = mountActions()

    await copyTableButton(wrapper).trigger('click')

    expect(wrapper.findAll('button').map(button => button.text())).not.toContain(en.shopping.copied)
    write.resolve()
  })

  it('shows an error toast and no copied state when the browser refuses the write', async () => {
    Object.defineProperty(navigator, 'clipboard', { value: { writeText: vi.fn(() => Promise.reject(new DOMException('denied', 'NotAllowedError'))) }, configurable: true })
    const wrapper = mountActions()

    await copyTableButton(wrapper).trigger('click')
    await flushPromises()

    expect({
      label: wrapper.findAll('button').map(button => button.text()).includes(en.shopping.copied),
      toasts: shownToasts(),
    }).toEqual({ label: false, toasts: [{ message: COPY_REFUSED, type: 'error' }] })
  })
})
