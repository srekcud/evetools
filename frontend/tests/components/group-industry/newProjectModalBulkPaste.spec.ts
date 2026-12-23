import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import NewProjectModal from '@/components/group-industry/NewProjectModal.vue'
import { apiRequest } from '@/services/api'
import {
  MAXIMUM_BLUEPRINT_COPIES,
  MAXIMUM_MATERIAL_EFFICIENCY,
  MAXIMUM_RUNS,
  MAXIMUM_TIME_EFFICIENCY,
  MINIMUM_BLUEPRINT_COPIES,
  MINIMUM_RUNS,
} from '@/components/group-industry/bulkPasteLines'
import { present } from '../../present'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PROJECTS_ENDPOINT = '/industry/projects'
const SEARCH_ENDPOINT = '/industry/search'
const LINE_RESULT = '[data-testid="bulk-line-result"]'
const FEROX = { typeId: 16227, typeName: 'Ferox', isT2: false }
const SABRE = { typeId: 22456, typeName: 'Sabre', isT2: false }
const OGRE_II = { typeId: 2446, typeName: 'Ogre II', isT2: true }
const NOMAD = { typeId: 33474, typeName: 'Nomad', isT2: false }
const CATALOG = [FEROX, SABRE, OGRE_II]

function searchedName(endpoint: string): string {
  return decodeURIComponent(new URL(endpoint, 'http://localhost').searchParams.get('q') ?? '')
}

function mountModal() {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation(async endpoint => {
    if (endpoint.startsWith(SEARCH_ENDPOINT)) {
      const query = searchedName(endpoint).toLowerCase()
      return { results: CATALOG.filter(product => product.typeName.toLowerCase().startsWith(query.slice(0, 3))) }
    }
    return { id: 'group-project-created' }
  })
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } })
  return mount(NewProjectModal, {
    global: { plugins: [i18n], stubs: { teleport: true } },
    props: { show: true },
  })
}

async function clickButton(wrapper: VueWrapper, label: string) {
  const button = wrapper.findAll('button').find(candidate => candidate.text() === label)
  expect(button, `button ${label}`).toBeDefined()
  await present(button).trigger('click')
}

async function pasteAndParse(wrapper: VueWrapper, text: string) {
  await clickButton(wrapper, 'Bulk Paste')
  await wrapper.get('textarea').setValue(text)
  await clickButton(wrapper, 'Parse & Add')
  await flushPromises()
}

function lineResults(wrapper: VueWrapper) {
  return wrapper.findAll(LINE_RESULT).map(row => ({ status: row.attributes('data-status'), text: row.text() }))
}

function onlyLineResult(wrapper: VueWrapper) {
  const results = lineResults(wrapper)
  expect(results).toHaveLength(1)
  return results[0]
}

function sentCreationBody(): Record<string, unknown> {
  const creationCall = vi.mocked(apiRequest).mock.calls.find(([endpoint]) => endpoint === PROJECTS_ENDPOINT)
  expect(creationCall, 'project creation request').toBeDefined()
  return JSON.parse(String(present(present(creationCall)[1]).body))
}

describe('NewProjectModal bulk paste results', () => {
  it('reports a recognized line with its item, ME, TE and runs and adds it with its resolved type id', async () => {
    const wrapper = mountModal()

    await pasteAndParse(wrapper, 'Ferox 2 4 x100')

    const result = onlyLineResult(wrapper)
    expect(result.status).toBe('recognized')
    expect(result.text).toContain('Ferox')
    expect(result.text).toContain('ME 2')
    expect(result.text).toContain('TE 4')
    expect(result.text).toContain('100 runs')

    await clickButton(wrapper, 'Create Project')
    await flushPromises()
    expect((sentCreationBody().items as unknown[])).toEqual([
      { typeId: FEROX.typeId, typeName: 'Ferox', meLevel: 2, teLevel: 4, runs: 100 },
    ])
  })

  it('recognizes an item whatever its letter case', async () => {
    const wrapper = mountModal()

    await pasteAndParse(wrapper, 'ferox 2 4 x100')

    expect(lineResults(wrapper).map(result => result.status)).toEqual(['recognized'])
  })

  it('reads lines pasted with Windows line endings', async () => {
    const wrapper = mountModal()

    await pasteAndParse(wrapper, 'Ferox 2 4 x100\r\nSabre 4 8 x20\r\n')

    expect(lineResults(wrapper).map(result => result.status)).toEqual(['recognized', 'recognized'])
  })

  it('reports an unknown item with the suggestion of the manufacturable items and does not add it', async () => {
    const wrapper = mountModal()

    await pasteAndParse(wrapper, 'Ferrox 2 4 x100')

    const result = onlyLineResult(wrapper)
    expect(result.status).toBe('unknown')
    expect(result.text).toContain('Ferrox')
    expect(result.text).toContain('Did you mean Ferox?')
    expect(wrapper.text()).toContain('No items added yet')
  })

  it('adds the suggested item with the efficiencies and runs of the line when the correction is accepted', async () => {
    const wrapper = mountModal()
    await pasteAndParse(wrapper, 'Ferrox 3 6 x40')

    await clickButton(wrapper, 'Correct')
    await flushPromises()

    expect(lineResults(wrapper).map(result => result.status)).toEqual(['recognized'])
    await clickButton(wrapper, 'Create Project')
    await flushPromises()
    expect((sentCreationBody().items as unknown[])).toEqual([
      { typeId: FEROX.typeId, typeName: 'Ferox', meLevel: 3, teLevel: 6, runs: 40 },
    ])
  })

  it('reports an unknown item without correction when nothing looks like it', async () => {
    const wrapper = mountModal()

    await pasteAndParse(wrapper, 'Zzzzzz 2 4 x100')

    const result = onlyLineResult(wrapper)
    expect(result.status).toBe('unknown')
    expect(wrapper.findAll('button').some(button => button.text() === 'Correct')).toBe(false)
  })

  it('reports a line that does not follow the format with the expected format and does not look the item up', async () => {
    const wrapper = mountModal()

    await pasteAndParse(wrapper, 'Ferox lots of runs')

    const result = onlyLineResult(wrapper)
    expect(result.status).toBe('invalid')
    expect(result.text).toContain('Ferox lots of runs')
    expect(result.text).toContain('Expected format: ItemName ME TE xRuns')
    expect(vi.mocked(apiRequest).mock.calls.some(([endpoint]) => endpoint.startsWith(SEARCH_ENDPOINT))).toBe(false)
  })

  it.each([
    ['Ferox 11 4 x100', 'ME must be between 0 and 10'],
    ['Ferox 2 21 x100', 'TE must be between 0 and 20'],
    ['Ferox 2 4 x0', 'Runs must be between 1 and 100000'],
  ])('reports the reason of the line %s', async (line, reason) => {
    const wrapper = mountModal()

    await pasteAndParse(wrapper, line)

    const result = onlyLineResult(wrapper)
    expect(result.status).toBe('invalid')
    expect(result.text).toContain(reason)
  })

  it('keeps the recognized lines and leaves only the lines to fix in the text area', async () => {
    const wrapper = mountModal()

    await pasteAndParse(wrapper, 'Ferox 2 4 x100\nFerrox 2 4 x10\nbroken line\nSabre 4 8 x20')

    expect(lineResults(wrapper).map(result => result.status)).toEqual(['recognized', 'unknown', 'invalid', 'recognized'])
    expect((wrapper.get('textarea').element as HTMLTextAreaElement).value).toBe('Ferrox 2 4 x10\nbroken line')
  })

  it('empties the text area when every line is recognized', async () => {
    const wrapper = mountModal()

    await pasteAndParse(wrapper, 'Ferox 2 4 x100\nSabre 4 8 x20')

    expect((wrapper.get('textarea').element as HTMLTextAreaElement).value).toBe('')
  })

  it('shows no line result before anything is pasted', async () => {
    const wrapper = mountModal()

    expect(wrapper.findAll(LINE_RESULT)).toHaveLength(0)
  })
})

describe('NewProjectModal bulk paste blueprint copies', () => {
  it('adds one identical item per copy and reports the repeat on the recognized line', async () => {
    const wrapper = mountModal()

    await pasteAndParse(wrapper, 'Ogre II 2 4 x10 *5')

    const result = onlyLineResult(wrapper)
    expect(result.status).toBe('recognized')
    expect(result.text).toContain('5 × Ogre II')
    expect(result.text).toContain('ME 2')
    expect(result.text).toContain('TE 4')
    expect(result.text).toContain('10 runs')

    await clickButton(wrapper, 'Create Project')
    await flushPromises()
    const ogreItem = { typeId: OGRE_II.typeId, typeName: 'Ogre II', meLevel: 2, teLevel: 4, runs: 10 }
    expect(sentCreationBody().items).toEqual(Array(5).fill(ogreItem))
  })

  it('keeps a line without a repeat suffix as a single item reported without a repeat', async () => {
    const wrapper = mountModal()

    await pasteAndParse(wrapper, 'Ferox 2 4 x100\nOgre II 2 4 x10 *3')

    const results = lineResults(wrapper)
    expect(results[0].text).not.toContain('×')
    expect(results[1].text).toContain('3 × Ogre II')
    await clickButton(wrapper, 'Create Project')
    await flushPromises()
    expect((sentCreationBody().items as { typeName: string }[]).map(item => item.typeName)).toEqual(['Ferox', 'Ogre II', 'Ogre II', 'Ogre II'])
  })

  it.each([
    ['Ogre II 2 4 x10 *0'],
    ['Ogre II 2 4 x10 *101'],
  ])('rejects the line %s with the copies reason and adds nothing', async line => {
    const wrapper = mountModal()

    await pasteAndParse(wrapper, line)

    const result = onlyLineResult(wrapper)
    expect(result.status).toBe('invalid')
    expect(result.text).toContain('Copies must be between 1 and 100')
    expect(wrapper.text()).toContain('No items added yet')
  })

  it('adds every copy of the line when the suggested correction is accepted', async () => {
    const wrapper = mountModal()
    await pasteAndParse(wrapper, 'Ogrr II 2 4 x10 *4')

    await clickButton(wrapper, 'Correct')
    await flushPromises()

    expect(onlyLineResult(wrapper).text).toContain('4 × Ogre II')
    await clickButton(wrapper, 'Create Project')
    await flushPromises()
    expect((sentCreationBody().items as { typeName: string }[]).map(item => item.typeName)).toEqual(Array(4).fill('Ogre II'))
  })
})

describe('NewProjectModal bulk paste format guidance', () => {
  it('explains misspelled copies with the faulty piece and the corrected line', async () => {
    const wrapper = mountModal()

    await pasteAndParse(wrapper, 'Nomad 5 10 1 [3]')

    const result = onlyLineResult(wrapper)
    expect(result.status).toBe('invalid')
    expect(result.text).toContain('"[3]" is not recognized: copies are written with a star, *3')
    expect(result.text).toContain('Did you mean Nomad 5 10 1 *3?')
    expect(wrapper.findAll('button').some(button => button.text() === 'Correct')).toBe(true)
  })

  it('analyses the corrected line, adds its items and removes it from the text area when Correct is clicked', async () => {
    const wrapper = mountModal()
    vi.mocked(apiRequest).mockImplementation(async endpoint => {
      if (endpoint.startsWith(SEARCH_ENDPOINT)) return { results: [NOMAD] }
      return { id: 'group-project-created' }
    })
    await pasteAndParse(wrapper, 'Nomad 5 10 1 [3]')

    await clickButton(wrapper, 'Correct')
    await flushPromises()

    const result = onlyLineResult(wrapper)
    expect(result.status).toBe('recognized')
    expect(result.text).toContain('3 × Nomad')
    expect((wrapper.get('textarea').element as HTMLTextAreaElement).value).toBe('')
    await clickButton(wrapper, 'Create Project')
    await flushPromises()
    const nomadItem = { typeId: NOMAD.typeId, typeName: 'Nomad', meLevel: 5, teLevel: 10, runs: 1 }
    expect(sentCreationBody().items).toEqual(Array(3).fill(nomadItem))
  })

  it('exposes the faulty field of a line rejected for its ME', async () => {
    const wrapper = mountModal()

    await pasteAndParse(wrapper, 'Ishtar 12 8 x50')

    const faultyField = wrapper.get(`${LINE_RESULT} [data-faulty-field]`)
    expect(faultyField.attributes('data-faulty-field')).toBe('materialEfficiency')
    expect(faultyField.text()).toBe('12')
  })

  it('does not split a line that does not follow the format and gives the generic message', async () => {
    const wrapper = mountModal()

    await pasteAndParse(wrapper, 'Ferox lots of runs')

    expect(wrapper.findAll(`${LINE_RESULT} [data-faulty-field]`)).toHaveLength(0)
    expect(onlyLineResult(wrapper).text).toContain('Ferox lots of runs')
  })

  it('words the generic message without square brackets', async () => {
    const wrapper = mountModal()

    await pasteAndParse(wrapper, 'Ferox lots of runs')

    const result = onlyLineResult(wrapper)
    expect(result.text).toContain('Expected format: ItemName ME TE xRuns, then *Copies if needed')
    expect(result.text.replace('Ferox lots of runs', '')).not.toContain('[')
  })

  it('shows the five fields of the format with their bounds and no square bracket when the mode opens', async () => {
    const wrapper = mountModal()

    await clickButton(wrapper, 'Bulk Paste')

    const anatomy = wrapper.get('[data-testid="bulk-format-anatomy"]')
    expect(anatomy.text()).toContain('Item')
    expect(anatomy.text()).toContain('ME')
    expect(anatomy.text()).toContain('TE')
    expect(anatomy.text()).toContain('Runs')
    expect(anatomy.text()).toContain('Copies')
    for (const bound of ['10', '20', '100000', '100']) expect(anatomy.text()).toContain(bound)
    expect(anatomy.text()).not.toContain('[')
  })

  it('points the misspelled copies token of the line as its faulty field', async () => {
    const wrapper = mountModal()

    await pasteAndParse(wrapper, 'Nomad 5 10 1 [3]')

    const faultyField = wrapper.get(`${LINE_RESULT} [data-faulty-field]`)
    expect(faultyField.attributes('data-faulty-field')).toBe('copiesSyntax')
    expect(faultyField.text()).toBe('[3]')
  })

  it.each([
    ['Ferox 2 21 x100', 'timeEfficiency', '21'],
    ['Ferox 2 4 x0', 'runs', 'x0'],
    ['Ferox 2 4 x10 *101', 'copies', '*101'],
  ])('points the exact faulty piece of the rejected line %s', async (line, field, faultyText) => {
    const wrapper = mountModal()

    await pasteAndParse(wrapper, line)

    const faultyFields = wrapper.findAll(`${LINE_RESULT} [data-faulty-field]`)
    expect(faultyFields).toHaveLength(1)
    expect(faultyFields[0].attributes('data-faulty-field')).toBe(field)
    expect(faultyFields[0].text()).toBe(faultyText)
  })

  it('gives each field of the anatomy its own rule with its exact bounds', async () => {
    const wrapper = mountModal()

    await clickButton(wrapper, 'Bulk Paste')

    const rules = wrapper.findAll('[data-testid="bulk-format-anatomy"] li').map(row => {
      const [name, rule] = row.findAll('span')
      return [name.text(), rule.text()]
    })
    expect(rules).toEqual([
      ['Item', 'exact product name'],
      ['ME', `0 to ${MAXIMUM_MATERIAL_EFFICIENCY}`],
      ['TE', `0 to ${MAXIMUM_TIME_EFFICIENCY}`],
      ['Runs', `${MINIMUM_RUNS} to ${MAXIMUM_RUNS}, the x is optional`],
      ['Copies', `optional, ${MINIMUM_BLUEPRINT_COPIES} to ${MAXIMUM_BLUEPRINT_COPIES}, 1 by default, always written with *`],
    ])
  })

  it('turns a corrected line whose copies exceed the maximum into an invalid result with the copies reason', async () => {
    const wrapper = mountModal()
    await pasteAndParse(wrapper, 'Ferox 2 4 x10 [101]')

    await clickButton(wrapper, 'Correct')
    await flushPromises()

    const result = onlyLineResult(wrapper)
    expect(result.status).toBe('invalid')
    expect(result.text).toContain(`Copies must be between ${MINIMUM_BLUEPRINT_COPIES} and ${MAXIMUM_BLUEPRINT_COPIES}`)
  })
})
