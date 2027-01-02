import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import IntelCompanionPilots from '@/components/intel/IntelCompanionPilots.vue'
import IntelPilotCard from '@/components/intel/IntelPilotCard.vue'
import IntelPilotsTable from '@/components/intel/IntelPilotsTable.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import type { PilotSummary } from '@/intel/pilotDanger'
import { K7_MDS } from '../../intel/chatLogFixtures'
import { MINUTE_MS, NOW_MS, reportOf } from '../../intel/intelFixtures'
import { cardOf, rowOf, summaryOf, unknownSummaryOf } from '../../intel/pilotDangerFixtures'

enableAutoUnmount(afterEach)

function globalOptions() {
  return { plugins: [createPinia(), createI18n({ legacy: false, locale: 'fr', messages: { en, fr } })] }
}

function dangersOf(...summaries: PilotSummary[]): ReadonlyMap<number, PilotSummary> {
  return new Map(summaries.map(summary => [summary.characterId, summary]))
}

describe('intel pilots table danger columns', () => {
  const rows = [
    rowOf('Aria Voss', 9001, { jumps: 12 }),
    rowOf('Brek Tarn', 9002, { jumps: 9 }),
    rowOf('Cass Orin', 9003, { jumps: 15 }),
    rowOf('Dras Okoye', 9004, { jumps: 21 }),
  ]
  const dangers = dangersOf(
    summaryOf(9002, { score: 41, level: 'medium', shipsDestroyed: 61, shipsLost: 7 }),
    summaryOf(9003, { score: 83, level: 'high', shipsDestroyed: 137, shipsLost: 29 }),
    unknownSummaryOf(9004),
  )

  function mountTable() {
    return mount(IntelPilotsTable, { props: { rows, dangers, selectedName: null, unnamedCount: 0 }, global: globalOptions() })
  }

  it('lists the highest danger first and keeps the original order for the pilots without a ready entry', () => {
    const wrapper = mountTable()

    const order = wrapper.findAll('tbody tr').map(line => rows.find(row => line.text().includes(row.name))?.name)

    expect(order).toEqual(['Cass Orin', 'Brek Tarn', 'Aria Voss', 'Dras Okoye'])
  })

  it('shows the note and the destroyed and lost counts of a ready pilot and "inconnu" without any note for the others', () => {
    const wrapper = mountTable()
    const lines = wrapper.findAll('tbody tr')
    const lineOf = (name: string) => lines.find(line => line.text().includes(name))?.text() ?? ''

    expect(lineOf('Cass Orin')).toContain('83')
    expect(lineOf('Cass Orin')).toContain('137')
    expect(lineOf('Cass Orin')).toContain('29')
    expect(lineOf('Cass Orin')).not.toContain('inconnu')
    expect(lineOf('Aria Voss')).toContain('inconnu')
    expect(lineOf('Dras Okoye')).toContain('inconnu')
    expect(lineOf('Aria Voss')).not.toMatch(/\b0\b/)
    expect(lineOf('Dras Okoye')).not.toMatch(/\b0\b/)
  })
})

describe('intel pilot card danger', () => {
  const row = rowOf('Aria Voss', 9001)

  function mountCard(summary: PilotSummary | null, card: ReturnType<typeof cardOf> | null) {
    return mount(IntelPilotCard, { props: { row, nowMs: NOW_MS, summary, card }, global: globalOptions() })
  }

  it('shows the note, the counts, the hints, the most used ships, the source note and a safe zKillboard link for a ready pilot', () => {
    const wrapper = mountCard(
      summaryOf(9001, { score: 83, level: 'high', shipsDestroyed: 137, shipsLost: 29 }),
      cardOf(9001),
    )
    const link = wrapper.get('a[href="https://zkillboard.com/character/9001/"]')
    const text = wrapper.text()

    expect(link.attributes('target')).toBe('_blank')
    expect(link.attributes('rel')).toBe('noopener noreferrer')
    expect(text).toContain('83')
    expect(text).toContain('137')
    expect(text).toContain('29')
    expect(text).toContain('14')
    expect(text).toContain('Loki')
    expect(text).toContain('Sabre')
    expect(text).toContain('Interdicteur')
    expect(text).toContain('Camp de porte')
    expect(text).toContain('Statistiques zKillboard, mises en cache 1 h. Note de danger calculée par evetools.')
  })

  it('shows the hotdrop hints read from the kills and losses, without any unknown line when nothing is missing', () => {
    const wrapper = mountCard(
      summaryOf(9001, { score: 83, level: 'high', shipsDestroyed: 137, shipsLost: 29 }),
      cardOf(9001, { hotdrop: { state: 'ready', retryAfterSeconds: null, hints: ['cyno', 'covert_cyno', 'black_ops', 'capital'], unknownHints: [] } }),
    )
    const chips = wrapper.findAll('ul[aria-label="Repères de hotdrop"] li').map(chip => chip.text())

    expect(chips).toEqual(['Cyno', 'Cyno covert', 'Black Ops', 'Capital'])
    expect(wrapper.text()).not.toContain('Pas assez de données')
  })

  it('says which hotdrop hints are unknown instead of showing their absence, with the retry delay when zKillboard is unavailable', () => {
    const wrapper = mountCard(
      summaryOf(9001, { score: 83, level: 'high', shipsDestroyed: 137, shipsLost: 29 }),
      cardOf(9001, { hotdrop: { state: 'unavailable', retryAfterSeconds: 45, hints: [], unknownHints: ['cyno', 'covert_cyno', 'black_ops', 'capital'] } }),
    )
    const note = wrapper.findAll('p').filter(paragraph => paragraph.text().startsWith('Pas assez'))[0]

    expect(wrapper.find('ul[aria-label="Repères de hotdrop"]').exists()).toBe(false)
    expect(note.text()).toBe('Pas assez de données pour le dire : Cyno, Cyno covert, Black Ops, Capital')
    expect(note.attributes('title')).toBe('zKillboard indisponible, réessai dans 45 s')
  })

  it('lists only the cyno hints as unknown when the pilot has kills but no loss', () => {
    const wrapper = mountCard(
      summaryOf(9001, { score: 83, level: 'high', shipsDestroyed: 137, shipsLost: 29 }),
      cardOf(9001, { hotdrop: { state: 'ready', retryAfterSeconds: null, hints: ['black_ops'], unknownHints: ['cyno', 'covert_cyno'] } }),
    )

    expect(wrapper.text()).toContain('Pas assez de données pour le dire : Cyno, Cyno covert')
    expect(wrapper.text()).not.toContain('Pas assez de données pour le dire : Cyno, Cyno covert, Black Ops')
  })

  it('shows the solo share, the average gang size, the kills read, the systems and the ships of the combat profile', () => {
    const wrapper = mountCard(summaryOf(9001, { score: 83, level: 'high', shipsDestroyed: 137, shipsLost: 29 }), cardOf(9001))
    const cells = wrapper.findAll('dl').filter(list => list.text().includes('Part solo'))[0].findAll('div').map(cell => cell.text())

    expect(cells).toEqual(['Part solo12 %', 'Gang moyen7,4', 'Kills lus200'])
    expect(wrapper.text()).toContain('Zones récentes')
    expect(wrapper.text()).toContain('Kisogo')
    expect(wrapper.text()).toContain('Perimeter')
    expect(wrapper.text()).toContain('Vaisseaux récents')
    expect(wrapper.text()).toContain('Sabre')
  })

  it('draws the twenty-four UTC hours with the kill count of each hour in its tooltip and a minimal bar for an empty hour', () => {
    const wrapper = mountCard(summaryOf(9001, { score: 83, level: 'high', shipsDestroyed: 137, shipsLost: 29 }), cardOf(9001))
    const hours = wrapper.findAll('[data-testid="combat-hours"] li')

    expect(hours).toHaveLength(24)
    expect(hours[17].attributes('title')).toBe('17 h UTC : 60 kills')
    expect(hours[17].find('i').attributes('style')).toContain('height: 100%')
    expect(hours[14].find('i').attributes('style')).toContain('height: 8.33')
    expect(hours[0].attributes('title')).toBe('0 h UTC : 0 kills')
    expect(hours[0].find('i').attributes('style')).toContain('height: 4%')
  })

  it('shows "inconnu" for a system or a ship whose name is not in the game data', () => {
    const wrapper = mountCard(summaryOf(9001, { score: 83, level: 'high', shipsDestroyed: 137, shipsLost: 29 }), cardOf(9001))

    expect(wrapper.text()).toContain('inconnu')
  })

  it('says the combat profile is unknown, without any figure, when fewer than five kills were read', () => {
    const wrapper = mountCard(
      summaryOf(9001, { score: 83, level: 'high', shipsDestroyed: 137, shipsLost: 29 }),
      cardOf(9001, { combat: { state: 'unknown', retryAfterSeconds: null, killCount: null, soloPercentage: null, averageGangSize: null, hourlyKills: [], systems: [], ships: [] } }),
    )

    expect(wrapper.text()).toContain('Profil de combat inconnu : il faut au moins 5 kills lus.')
    expect(wrapper.text()).not.toContain('Part solo')
    expect(wrapper.find('[data-testid="combat-hours"]').exists()).toBe(false)
  })

  it('gives the retry delay in the tooltip of the unknown combat profile when zKillboard is unavailable', () => {
    const wrapper = mountCard(
      summaryOf(9001, { score: 83, level: 'high', shipsDestroyed: 137, shipsLost: 29 }),
      cardOf(9001, { combat: { state: 'unavailable', retryAfterSeconds: 45, killCount: null, soloPercentage: null, averageGangSize: null, hourlyKills: [], systems: [], ships: [] } }),
    )
    const note = wrapper.findAll('p').filter(paragraph => paragraph.text().startsWith('Profil de combat inconnu'))[0]

    expect(note.attributes('title')).toBe('zKillboard indisponible, réessai dans 45 s')
  })

  it('shows "inconnu" and neither a note nor a hint for a pilot zKillboard knows nothing about', () => {
    const wrapper = mount(IntelPilotCard, {
      props: {
        row: rowOf('Aria Voss', 9001, { ships: [] }),
        nowMs: NOW_MS,
        summary: unknownSummaryOf(9001),
        card: cardOf(9001, { state: 'unknown', score: null, level: null, shipsDestroyed: null, shipsLost: null, recentKills: 0, topShips: [], hints: [] }),
      },
      global: globalOptions(),
    })
    const text = wrapper.text()

    expect(text).toContain('inconnu')
    expect(text).not.toContain('83')
    expect(text).not.toContain('Interdicteur')
    expect(text).not.toContain('Camp de porte')
    expect(text).not.toContain('Cyno')
    expect(text).not.toContain('Part solo')
    expect(text).not.toContain('Profil de combat')
    expect(text).not.toContain('Loki')
  })
})

describe('intel companion hostile pilots', () => {
  const names = ['Aria Voss', 'Brek Tarn', 'Cass Orin', 'Dras Okoye', 'Eno Hale', 'Fia Rask', 'Gor Vane']
  const rows = names.map((name, index) => rowOf(name, 9001 + index))
  const dangers = dangersOf(...rows.map((row, index) => summaryOf(row.characterId ?? 0, { score: 10 + index * 11, level: 'medium' })))

  it('lists at most five pilots', () => {
    const wrapper = mount(IntelCompanionPilots, { props: { rows, dangers }, global: globalOptions() })

    expect(wrapper.findAll('[data-testid="intel-companion-pilot"]')).toHaveLength(5)
  })

  it('shows the note of the pilot and emits the character id when the pilot is picked', async () => {
    const wrapper = mount(IntelCompanionPilots, {
      props: { rows: [rowOf('Cass Orin', 9003)], dangers: dangersOf(summaryOf(9003, { score: 83, level: 'high' })) },
      global: globalOptions(),
    })
    const pilot = wrapper.get('[data-testid="intel-companion-pilot"]')
    const target = pilot.element.tagName === 'BUTTON' ? pilot : pilot.get('button')

    await target.trigger('click')

    expect(pilot.text()).toContain('Cass Orin')
    expect(pilot.text()).toContain('83')
    expect(wrapper.emitted('select')).toEqual([[9003]])
  })
})

describe('intel pilot ships', () => {
  const pairedRow = rowOf('Aria Voss', 9001, { ships: ['Loki', 'Sabre'], unassignedShips: ['Rifter'] })
  const unpairedRow = rowOf('Dras Okoye', 9002, { ships: [], unassignedShips: ['Rifter'] })
  const silentRow = rowOf('Kel Marrin', 9003, { ships: [], unassignedShips: [] })

  it('lists the own ships of a pilot in the table with the unassigned ships apart, and "non précisé" when there are none', () => {
    const wrapper = mount(IntelPilotsTable, { props: { rows: [pairedRow, unpairedRow, silentRow], dangers: new Map(), selectedName: null, unnamedCount: 0 }, global: globalOptions() })
    const lineOf = (name: string) => wrapper.findAll('tbody tr').find(line => line.text().includes(name))?.text() ?? ''

    expect(lineOf('Aria Voss')).toContain('Loki, Sabre')
    expect(lineOf('Aria Voss')).toContain('non attribué : Rifter')
    expect(lineOf('Aria Voss')).not.toContain('non précisé')
    expect(lineOf('Dras Okoye')).toContain('non attribué : Rifter')
    expect(lineOf('Dras Okoye')).not.toContain('non précisé')
    expect(lineOf('Kel Marrin')).toContain('non précisé')
    expect(lineOf('Kel Marrin')).not.toContain('non attribué')
  })

  it('shows the own ships and the unassigned ships on the pilot card and on each report of its history', () => {
    const history = [
      reportOf(K7_MDS, 5 * MINUTE_MS, { pilots: ['Aria Voss', 'Dras Okoye'], ships: ['Loki', 'Rifter'], pilotShips: [{ pilot: 'Aria Voss', ships: ['Loki'] }] }),
      reportOf(K7_MDS, 9 * MINUTE_MS, { pilots: ['Aria Voss', 'Dras Okoye'], ships: ['Rifter'] }),
    ]
    const wrapper = mount(IntelPilotCard, { props: { row: { ...pairedRow, history }, nowMs: NOW_MS, summary: null, card: null }, global: globalOptions() })
    const text = wrapper.text()

    expect(text).toContain('Loki, Sabre')
    expect(text).toContain('non attribué : Rifter')
    expect(text).toContain('K7-MDS · Loki · non attribué : Rifter')
    expect(text).toContain('K7-MDS · non attribué : Rifter')
  })

  it('shows "non précisé" on the card of a pilot without ships and the unassigned ships in the companion line', () => {
    const card = mount(IntelPilotCard, { props: { row: silentRow, nowMs: NOW_MS, summary: null, card: null }, global: globalOptions() })
    const companion = mount(IntelCompanionPilots, { props: { rows: [pairedRow, unpairedRow], dangers: new Map() }, global: globalOptions() })

    expect(card.text()).toContain('non précisé')
    expect(card.text()).not.toContain('non attribué')
    expect(companion.text()).toContain('Loki, Sabre · non attribué : Rifter')
    expect(companion.text()).toContain('non attribué : Rifter')
  })
})
