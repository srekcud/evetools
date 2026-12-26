import { launchJobSplitOf } from '@/utils/launchJobSplit'

describe('launchJobSplitOf', () => {
  it('gives one row per character, in the order the characters first appear', () => {
    const rows = launchJobSplitOf([
      { characterName: 'Bravo', runs: 116, count: 3 },
      { characterName: 'Alpha', runs: 115, count: 2 },
      { characterName: 'Bravo', runs: 115, count: 1 },
    ])

    expect(rows.map(row => row.characterName)).toEqual(['Bravo', 'Alpha'])
    expect(rows[0].groups).toEqual([{ count: 3, runs: 116 }, { count: 1, runs: 115 }])
    expect(rows[1].groups).toEqual([{ count: 2, runs: 115 }])
  })

  it('totals the jobs and the runs of each character', () => {
    const [bravo] = launchJobSplitOf([
      { characterName: 'Bravo', runs: 116, count: 3 },
      { characterName: 'Bravo', runs: 115, count: 1 },
    ])

    expect(bravo.jobCount).toBe(4)
    expect(bravo.runCount).toBe(463)
  })

  it('keeps the jobs without a character in a row of their own', () => {
    const rows = launchJobSplitOf([
      { characterName: 'Alpha', runs: 115, count: 2 },
      { characterName: null, runs: 100, count: 1 },
    ])

    expect(rows.map(row => row.characterName)).toEqual(['Alpha', null])
  })

  it('writes what to type for a character as one count × runs line per group, without thousands separators', () => {
    const [row] = launchJobSplitOf([
      { characterName: 'Alpha', runs: 1200, count: 3 },
      { characterName: 'Alpha', runs: 999, count: 1 },
    ])

    expect(row.copyText).toBe('3 × 1200\n1 × 999')
  })

  it('gives no row when there is no job', () => {
    expect(launchJobSplitOf([])).toEqual([])
  })
})
