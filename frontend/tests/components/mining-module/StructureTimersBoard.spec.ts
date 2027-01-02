import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { defineComponent } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { apiRequest } from '@/services/api'
import { useAuthStore } from '@/stores/auth'
import StructureTimersBoard from '@/components/mining-module/StructureTimersBoard.vue'
import {
  ARMOR_TIMER,
  CORPORATION_ALPHA,
  CORPORATION_BETA,
  HULL_TIMER_SOON,
  MANUAL_TIMER,
  NOW,
  TIMERS_PATH,
  timer,
} from './structureTimersFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

enableAutoUnmount(afterEach)

const SYSTEM_SEARCH_STUB = defineComponent({
  props: { label: { type: String, required: true }, noneLabel: { type: String, required: true }, modelValue: { type: Object, default: null } },
  emits: ['update:modelValue'],
  template: '<button type="button" data-pick-system @click="$emit(\'update:modelValue\', { solarSystemId: 30002659, solarSystemName: \'Dodixie\', security: 0.9, regionName: \'Sinq Laison\' })">{{ label }}</button>',
})

function signIn(corporations: Record<number, string>): void {
  const authStore = useAuthStore()
  authStore.user = {
    characters: Object.entries(corporations).map(([corporationId, corporationName]) => ({ corporationId: Number(corporationId), corporationName })),
  } as never
}

async function mountBoard(loaded: unknown, corporationIds: number[] = [CORPORATION_ALPHA], locale = 'en'): Promise<VueWrapper> {
  vi.mocked(apiRequest).mockImplementation(async (endpoint: string, options?: { method?: string }) => {
    if (endpoint === TIMERS_PATH && (options?.method ?? 'GET') === 'GET') {
      if (loaded instanceof Error) throw loaded
      return loaded as never
    }
    return undefined as never
  })
  const wrapper = mount(StructureTimersBoard, {
    props: { corporationIds },
    global: {
      plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })],
      stubs: { MiningSolarSystemSearch: SYSTEM_SEARCH_STUB, LoadingSpinner: true },
    },
    attachTo: document.body,
  })
  await flushPromises()
  return wrapper
}

function rowOf(wrapper: VueWrapper, id: string) {
  return wrapper.get(`[data-timer-id="${id}"]`)
}

beforeEach(() => {
  setActivePinia(createPinia())
  signIn({ [CORPORATION_ALPHA]: 'Alpha Mining Corp', [CORPORATION_BETA]: 'Beta Logistics' })
  vi.mocked(apiRequest).mockReset()
  vi.useFakeTimers({ toFake: ['Date', 'setInterval', 'clearInterval'] })
  vi.setSystemTime(new Date(NOW))
})

afterEach(() => {
  vi.useRealTimers()
  document.body.innerHTML = ''
})

describe('StructureTimersBoard rows', () => {
  it('lists the timers in the order of the API with kind, structure, system, UTC exit time and source', async () => {
    const wrapper = await mountBoard([MANUAL_TIMER, HULL_TIMER_SOON, ARMOR_TIMER])

    expect(wrapper.findAll('[data-timer-id]').map(row => row.attributes('data-timer-id'))).toEqual([MANUAL_TIMER.id, HULL_TIMER_SOON.id, ARMOR_TIMER.id])
    const armor = rowOf(wrapper, ARMOR_TIMER.id)
    expect({
      kind: armor.get('[data-timer-kind]').text(),
      structure: armor.get('[data-timer-structure]').text(),
      system: armor.get('[data-timer-system]').text(),
      exitAt: armor.get('[data-timer-exit-at]').text(),
      exitAtAttribute: armor.get('[data-timer-exit-at]').attributes('datetime'),
      source: armor.get('[data-timer-source]').text(),
      hasNote: armor.find('[data-timer-note]').exists(),
    }).toEqual({
      kind: 'Armor',
      structure: 'Astrahus',
      system: 'Dodixie',
      exitAt: '2027-01-03 18:30',
      exitAtAttribute: ARMOR_TIMER.exitAt,
      source: 'Notification',
      hasNote: false,
    })
    const manual = rowOf(wrapper, MANUAL_TIMER.id)
    expect([manual.get('[data-timer-structure]').text(), manual.get('[data-timer-source]').text(), manual.get('[data-timer-note]').text()]).toEqual(['Rock Hollow', 'By hand', 'bring logistics'])
  })

  it('names a structure known only by its id and shows an unknown marker when nothing identifies it or its system', async () => {
    const wrapper = await mountBoard([
      timer({ id: 'a', structureTypeName: null, structureId: 1035000000999 }),
      timer({ id: 'b', structureTypeName: null, structureId: null, structureName: null, solarSystemName: null, solarSystemId: null }),
    ])

    expect(rowOf(wrapper, 'a').get('[data-timer-structure]').text()).toBe('Structure #1035000000999')
    expect(rowOf(wrapper, 'b').find('[data-timer-structure]').exists()).toBe(false)
    expect(rowOf(wrapper, 'b').find('[data-timer-system]').exists()).toBe(false)
  })

  it.each([
    [ARMOR_TIMER, '1 d 6 h', 'later'],
    [HULL_TIMER_SOON, '45 min', 'urgent'],
    [MANUAL_TIMER, 'Exited', 'exited'],
    [timer({ id: 'soon', exitAt: '2027-01-02T15:20:00+00:00' }), '3 h 20 min', 'soon'],
  ])('shows the time remaining and the urgency of a timer (%#)', async (subject, expectedText, expectedUrgency) => {
    const wrapper = await mountBoard([subject])

    const row = rowOf(wrapper, subject.id)
    expect([row.get('[data-timer-remaining]').text(), row.attributes('data-urgency')]).toEqual([expectedText, expectedUrgency])
  })

  it('updates the remaining time as the clock ticks', async () => {
    const wrapper = await mountBoard([HULL_TIMER_SOON])
    expect(rowOf(wrapper, HULL_TIMER_SOON.id).get('[data-timer-remaining]').text()).toBe('45 min')

    vi.setSystemTime(new Date('2027-01-02T12:29:30+00:00'))
    vi.advanceTimersByTime(30_000)
    await flushPromises()

    expect(rowOf(wrapper, HULL_TIMER_SOON.id).get('[data-timer-remaining]').text()).toBe('15 min')
  })

  it('translates the remaining time and the kind in French', async () => {
    const wrapper = await mountBoard([ARMOR_TIMER, HULL_TIMER_SOON], [CORPORATION_ALPHA], 'fr')

    expect(rowOf(wrapper, ARMOR_TIMER.id).get('[data-timer-remaining]').text()).toBe('1 j 6 h')
    expect(rowOf(wrapper, HULL_TIMER_SOON.id).get('[data-timer-kind]').text()).toBe('Coque')
  })

  it('names the corporation of each timer only when the user belongs to several', async () => {
    const single = await mountBoard([ARMOR_TIMER])
    expect(single.find('[data-timer-corporation]').exists()).toBe(false)

    const several = await mountBoard([timer({ id: 'beta', corporationId: CORPORATION_BETA })], [CORPORATION_ALPHA, CORPORATION_BETA])
    expect(several.get('[data-timer-corporation]').text()).toBe('Beta Logistics')
  })

  it('keeps a very long structure name on one line with its full text as a tooltip', async () => {
    const longName = 'Ihakana - Deep Core Tatara Of The Southern Belt Mining Consortium'
    const wrapper = await mountBoard([timer({ id: 'long', structureName: longName })])

    const cell = rowOf(wrapper, 'long').get('[data-timer-structure]')
    expect([cell.text(), cell.attributes('title'), cell.classes('truncate')]).toEqual([longName, longName, true])
  })
})

describe('StructureTimersBoard states', () => {
  it('explains where timers come from when the board is empty', async () => {
    const wrapper = await mountBoard([])

    expect(wrapper.get('[data-empty-timers]').text()).toContain('lost its shield or armor')
    expect(wrapper.find('table').exists()).toBe(false)
  })

  it('shows an error banner instead of an empty board when the load fails', async () => {
    vi.spyOn(console, 'error').mockImplementation(() => {})
    const wrapper = await mountBoard(new Error('HTTP 500'))

    expect(wrapper.text()).toContain('The timers could not be loaded.')
    expect(wrapper.find('[data-empty-timers]').exists()).toBe(false)
  })

  it('offers to add a timer only when the user has a player corporation', async () => {
    expect((await mountBoard([], [CORPORATION_ALPHA])).find('[data-add-timer]').exists()).toBe(true)
    expect((await mountBoard([], [])).find('[data-add-timer]').exists()).toBe(false)
  })
})

describe('StructureTimersBoard removal', () => {
  it('asks for confirmation, then deletes the timer and reloads the board', async () => {
    const wrapper = await mountBoard([ARMOR_TIMER, MANUAL_TIMER])
    vi.mocked(apiRequest).mockClear()

    await rowOf(wrapper, ARMOR_TIMER.id).get('[data-remove-timer]').trigger('click')
    expect(vi.mocked(apiRequest)).not.toHaveBeenCalled()
    expect(document.body.textContent).toContain('Remove the timer?')
    await document.body.querySelector<HTMLButtonElement>('button.btn-danger')?.click()
    await flushPromises()

    expect(vi.mocked(apiRequest).mock.calls.map(([endpoint, options]) => `${options?.method ?? 'GET'} ${endpoint}`)).toEqual([`DELETE ${TIMERS_PATH}/${ARMOR_TIMER.id}`, `GET ${TIMERS_PATH}`])
  })

  it('names the timer removal control for assistive technology', async () => {
    const wrapper = await mountBoard([ARMOR_TIMER])

    expect(rowOf(wrapper, ARMOR_TIMER.id).get('[data-remove-timer]').attributes('aria-label')).toBe('Remove this timer')
  })
})

describe('StructureTimersBoard form', () => {
  async function openForm(wrapper: VueWrapper): Promise<void> {
    await wrapper.get('[data-add-timer]').trigger('click')
    await flushPromises()
  }

  function field(name: string): HTMLInputElement | HTMLSelectElement {
    const element = document.body.querySelector<HTMLInputElement | HTMLSelectElement>(`[name="${name}"]`)
    if (element === null) throw new Error(`Missing field ${name}`)
    return element
  }

  async function fill(name: string, value: string): Promise<void> {
    const element = field(name)
    element.value = value
    element.dispatchEvent(new Event(element instanceof HTMLSelectElement ? 'change' : 'input', { bubbles: true }))
    await flushPromises()
  }

  it('posts the timer with the exit time read as UTC and blank texts as null, then closes', async () => {
    const wrapper = await mountBoard([])
    await openForm(wrapper)
    document.body.querySelector<HTMLButtonElement>('[data-pick-system]')?.click()
    await fill('kind', 'hull')
    await fill('structureName', '  Rock Hollow  ')
    await fill('exitAt', '2027-01-03T18:30')
    await fill('note', '   ')
    vi.mocked(apiRequest).mockClear()

    document.body.querySelector<HTMLFormElement>('[data-testid="timer-form"]')?.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))
    await flushPromises()

    const [endpoint, options] = vi.mocked(apiRequest).mock.calls[0]
    expect([endpoint, options?.method]).toEqual([TIMERS_PATH, 'POST'])
    expect(JSON.parse(options?.body as string)).toEqual({
      corporationId: CORPORATION_ALPHA,
      kind: 'hull',
      solarSystemId: 30002659,
      structureName: 'Rock Hollow',
      exitAt: '2027-01-03T18:30:00+00:00',
      note: null,
    })
    expect(document.body.querySelector('[data-testid="timer-form"]')).toBeNull()
  })

  it('asks for a corporation only when the user has several and posts the chosen one', async () => {
    const wrapper = await mountBoard([], [CORPORATION_ALPHA, CORPORATION_BETA])
    await openForm(wrapper)
    document.body.querySelector<HTMLButtonElement>('[data-pick-system]')?.click()
    await fill('corporationId', String(CORPORATION_BETA))
    await fill('exitAt', '2027-01-03T18:30')
    expect(Array.from(document.body.querySelectorAll('[name="corporationId"] option')).map(option => option.textContent)).toEqual(['Alpha Mining Corp', 'Beta Logistics'])
    vi.mocked(apiRequest).mockClear()

    document.body.querySelector<HTMLFormElement>('[data-testid="timer-form"]')?.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))
    await flushPromises()

    expect(JSON.parse(vi.mocked(apiRequest).mock.calls[0][1]?.body as string).corporationId).toBe(CORPORATION_BETA)
  })

  it('does not ask for a corporation with a single one', async () => {
    const wrapper = await mountBoard([])
    await openForm(wrapper)

    expect(document.body.querySelector('[name="corporationId"]')).toBeNull()
  })

  it('refuses to submit without a system or an exit time and names what is missing', async () => {
    const wrapper = await mountBoard([])
    await openForm(wrapper)
    vi.mocked(apiRequest).mockClear()

    document.body.querySelector<HTMLFormElement>('[data-testid="timer-form"]')?.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))
    await flushPromises()

    expect(vi.mocked(apiRequest)).not.toHaveBeenCalled()
    expect(document.body.querySelector('[data-testid="timer-system-error"]')?.textContent).toBe('Pick a solar system.')
    expect(document.body.querySelector('[data-testid="timer-exit-at-error"]')?.textContent).toBe('Enter the exit time.')
  })

  it('keeps the form open and shows the message of the server when it refuses the timer', async () => {
    const wrapper = await mountBoard([])
    await openForm(wrapper)
    document.body.querySelector<HTMLButtonElement>('[data-pick-system]')?.click()
    await fill('exitAt', '2027-01-01T18:30')
    vi.mocked(apiRequest).mockRejectedValueOnce(new Error('The exit time must be in the future and within 30 days'))

    document.body.querySelector<HTMLFormElement>('[data-testid="timer-form"]')?.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))
    await flushPromises()

    expect(document.body.querySelector('[data-testid="timer-form-error"]')?.textContent).toBe('The exit time must be in the future and within 30 days')
    expect(document.body.querySelector('[data-testid="timer-form"]')).not.toBeNull()
  })
})
