import { enableAutoUnmount, type VueWrapper } from '@vue/test-utils'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { mountMainLayoutAt } from './mainLayoutHarness'

enableAutoUnmount(afterEach)

const STATUS = '[data-testid="esi-status"]'
const DIAMOND = '[data-testid="esi-status-diamond"]'
const READER_TEXT = '[data-testid="esi-status-reader"]'
const FULL_LABEL = '[data-testid="esi-status-label"]'
const PLAYERS = '[data-testid="esi-players"]'
const PLAYERS_UNKNOWN = '[data-testid="esi-players-unknown"]'
const VIP = '[data-testid="esi-vip"]'
const NARROW_VIEWPORT_WIDTH = 800

const SERVER_STATUS = { server_version: '3052984', start_time: '2026-12-23T11:00:00Z' }

async function mountWithStatus(answer: { status: number; body: unknown } | 'network-error', viewportWidth?: number): Promise<VueWrapper> {
  const { wrapper } = await mountMainLayoutAt('/dashboard', { esiStatusAnswer: answer, viewportWidth })
  return wrapper
}

function classesOf(wrapper: VueWrapper, selector: string): string[] {
  return (wrapper.find(selector).attributes('class') ?? '').split(/\s+/)
}

describe('MainLayout Tranquility status', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('is never hidden below xl: the status container carries no hidden class and the coloured diamond names the state for assistive technology', async () => {
    const wrapper = await mountWithStatus({ status: 200, body: { ...SERVER_STATUS, players: 23_456, vip: false } }, NARROW_VIEWPORT_WIDTH)

    const diamond = wrapper.get(DIAMOND)
    expect({
      containerHidden: classesOf(wrapper, STATUS).includes('hidden'),
      diamondRole: diamond.attributes('role'),
      diamondLabel: diamond.attributes('aria-label'),
      diamondColour: diamond.classes().includes('bg-emerald-400'),
      readerText: wrapper.get(READER_TEXT).text(),
      fullLabelOnlyFromXl: ['hidden', 'xl:inline'].every(token => classesOf(wrapper, FULL_LABEL).includes(token)),
    }).toEqual({
      containerHidden: false,
      diamondRole: 'img',
      diamondLabel: en.header.esiOkTitle.replace('{players}', '23,456'),
      diamondColour: true,
      readerText: en.header.esiOkTitle.replace('{players}', '23,456'),
      fullLabelOnlyFromXl: true,
    })
  })

  it('shows an unknown player count as UnknownValue and never as 0, in the title as well', async () => {
    const wrapper = await mountWithStatus({ status: 200, body: { ...SERVER_STATUS, vip: false } })

    expect({
      unknownShown: wrapper.find(PLAYERS_UNKNOWN).exists(),
      knownShown: wrapper.find(PLAYERS).exists(),
      title: wrapper.get(STATUS).attributes('title'),
      diamondLabel: wrapper.get(DIAMOND).attributes('aria-label'),
    }).toEqual({
      unknownShown: true,
      knownShown: false,
      title: en.header.esiOkTitleUnknownPlayers,
      diamondLabel: en.header.esiOkTitleUnknownPlayers,
    })
    expect(en.header.esiOkTitleUnknownPlayers).not.toMatch(/\b0\b/)
  })

  it('treats a player count that is not a number as unknown', async () => {
    const wrapper = await mountWithStatus({ status: 200, body: { ...SERVER_STATUS, players: '1234', vip: false } })

    expect({ unknownShown: wrapper.find(PLAYERS_UNKNOWN).exists(), knownShown: wrapper.find(PLAYERS).exists() }).toEqual({ unknownShown: true, knownShown: false })
  })

  it('shows a real zero player count as 0', async () => {
    const wrapper = await mountWithStatus({ status: 200, body: { ...SERVER_STATUS, players: 0, vip: false } })

    expect({
      known: wrapper.find(PLAYERS).text(),
      unknownShown: wrapper.find(PLAYERS_UNKNOWN).exists(),
      title: wrapper.get(STATUS).attributes('title'),
    }).toEqual({ known: '0', unknownShown: false, title: en.header.esiOkTitle.replace('{players}', '0') })
  })

  it('shows the VIP mode in amber and nothing when the server is open', async () => {
    const vipWrapper = await mountWithStatus({ status: 200, body: { ...SERVER_STATUS, players: 120, vip: true } })
    const openWrapper = await mountWithStatus({ status: 200, body: { ...SERVER_STATUS, players: 120, vip: false } })

    expect({
      vipText: vipWrapper.find(VIP).text(),
      vipAmber: vipWrapper.find(VIP).classes().includes('text-amber-300'),
      openHasVip: openWrapper.find(VIP).exists(),
    }).toEqual({ vipText: en.header.esiVip, vipAmber: true, openHasVip: false })
  })

  it('keeps the rate limited and unavailable states with their colours and no player count', async () => {
    const limited = await mountWithStatus({ status: 420, body: {} })
    const limitedState = {
      diamondAmber: limited.get(DIAMOND).classes().includes('bg-amber-400'),
      label: limited.get(DIAMOND).attributes('aria-label'),
      players: limited.find(PLAYERS).exists() || limited.find(PLAYERS_UNKNOWN).exists(),
    }
    const down = await mountWithStatus('network-error')

    expect(limitedState).toEqual({ diamondAmber: true, label: en.header.esiRateLimitedTitle, players: false })
    expect({
      diamondRed: down.get(DIAMOND).classes().includes('bg-red-400'),
      label: down.get(DIAMOND).attributes('aria-label'),
      players: down.find(PLAYERS).exists() || down.find(PLAYERS_UNKNOWN).exists(),
    }).toEqual({ diamondRed: true, label: en.header.esiUnavailable, players: false })
  })

  it('has the VIP and unknown-players labels in French as well', () => {
    expect([typeof fr.header.esiVip, typeof fr.header.esiOkTitleUnknownPlayers]).toEqual(['string', 'string'])
  })
})
