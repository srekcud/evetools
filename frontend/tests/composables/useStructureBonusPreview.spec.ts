import { flushPromises } from '@vue/test-utils'
import { nextTick, ref } from 'vue'
import type { StructureBonusPreview } from '@/stores/industry'
import { useStructureBonusPreview } from '@/composables/useStructureBonusPreview'
import { apiRequest } from '@/services/api'
import { mountComposable } from './mountComposable'

vi.mock('@/services/api', async importOriginal => ({
  ...(await importOriginal<typeof import('@/services/api')>()),
  apiRequest: vi.fn(),
}))

const PREVIEW_DEBOUNCE_MS = 300
const BONUS_PREVIEW_PATH = '/industry/structures/bonus-preview'

const RAITARU_PREVIEW: StructureBonusPreview = {
  manufacturingMaterialBonus: 1,
  manufacturingTimeBonus: 15,
  reactionMaterialBonus: 0,
  reactionTimeBonus: 0,
  hullToSpecify: false,
  unrecognisedRigs: [],
}

function mountPreview() {
  const isFormOpen = ref(false)
  const structureType = ref('raitaru')
  const securityType = ref<'highsec' | 'lowsec' | 'nullsec'>('highsec')
  const rigs = ref<string[]>([])
  const { result } = mountComposable(() => useStructureBonusPreview(isFormOpen, structureType, securityType, rigs))
  return { preview: result, isFormOpen, structureType, rigs }
}

function previewCalls() {
  return vi.mocked(apiRequest).mock.calls.filter(([endpoint]) => endpoint === BONUS_PREVIEW_PATH)
}

describe('useStructureBonusPreview', () => {
  beforeEach(() => {
    vi.useFakeTimers()
    vi.mocked(apiRequest).mockReset()
    vi.spyOn(console, 'error').mockImplementation(() => undefined)
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('asks nothing while the form is closed', async () => {
    const { structureType } = mountPreview()

    structureType.value = 'azbel'
    await nextTick()
    await vi.advanceTimersByTimeAsync(PREVIEW_DEBOUNCE_MS)

    expect(previewCalls()).toEqual([])
  })

  it('previews the configuration once the form opens, after the debounce', async () => {
    vi.mocked(apiRequest).mockResolvedValue(RAITARU_PREVIEW)
    const { preview, isFormOpen, rigs } = mountPreview()

    isFormOpen.value = true
    await nextTick()
    rigs.value.push('Standup M-Set Test')
    await nextTick()
    const beforeDebounce = previewCalls().length
    await vi.advanceTimersByTimeAsync(PREVIEW_DEBOUNCE_MS)
    await flushPromises()

    expect({
      beforeDebounce,
      bodies: previewCalls().map(([, options]) => JSON.parse(String(options?.body))),
      shown: preview.bonusPreview.value,
      failed: preview.bonusPreviewFailed.value,
    }).toEqual({
      beforeDebounce: 0,
      bodies: [{ securityType: 'highsec', structureType: 'raitaru', rigs: ['Standup M-Set Test'] }],
      shown: RAITARU_PREVIEW,
      failed: false,
    })
  })

  it('flags an unavailable preview', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('boom'))
    const { preview, isFormOpen } = mountPreview()

    isFormOpen.value = true
    await nextTick()
    await vi.advanceTimersByTimeAsync(PREVIEW_DEBOUNCE_MS)
    await flushPromises()

    expect({ shown: preview.bonusPreview.value, failed: preview.bonusPreviewFailed.value }).toEqual({ shown: null, failed: true })
  })

  it('drops the response of a configuration that changed while it was loading', async () => {
    let answerFirst: (value: StructureBonusPreview) => void = () => undefined
    vi.mocked(apiRequest)
      .mockImplementationOnce(() => new Promise(resolve => { answerFirst = resolve }))
      .mockResolvedValue({ ...RAITARU_PREVIEW, manufacturingMaterialBonus: 9 })
    const { preview, isFormOpen, structureType } = mountPreview()
    isFormOpen.value = true
    await nextTick()
    await vi.advanceTimersByTimeAsync(PREVIEW_DEBOUNCE_MS)

    structureType.value = 'azbel'
    await nextTick()
    answerFirst(RAITARU_PREVIEW)
    await flushPromises()
    const afterStaleAnswer = preview.bonusPreview.value
    await vi.advanceTimersByTimeAsync(PREVIEW_DEBOUNCE_MS)
    await flushPromises()

    expect({ afterStaleAnswer, final: preview.bonusPreview.value?.manufacturingMaterialBonus }).toEqual({ afterStaleAnswer: null, final: 9 })
  })
})
