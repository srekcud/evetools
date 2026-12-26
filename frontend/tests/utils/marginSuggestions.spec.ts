import { marginSuggestionsOf, OPPORTUNITY_SUGGESTION_COUNT } from '@/utils/marginSuggestions'

const item = (typeId: number, typeName: string) => ({ typeId, typeName, meLevel: 10, teLevel: 20, runs: 1 })

describe('marginSuggestionsOf', () => {
  it('lists the final products of the projects that are not completed', () => {
    const { projectProducts } = marginSuggestionsOf([
      { status: 'in_progress', items: [item(1, 'Alpha'), item(2, 'Bravo')] },
      { status: 'completed', items: [item(3, 'Charlie')] },
      { status: 'draft', items: [item(4, 'Delta')] },
    ], [])

    expect(projectProducts).toEqual([{ typeId: 1, typeName: 'Alpha' }, { typeId: 2, typeName: 'Bravo' }, { typeId: 4, typeName: 'Delta' }])
  })

  it('lists a product once when several projects make it', () => {
    const { projectProducts } = marginSuggestionsOf([
      { status: 'in_progress', items: [item(1, 'Alpha')] },
      { status: 'selling', items: [item(1, 'Alpha'), item(2, 'Bravo')] },
    ], [])

    expect(projectProducts.map(product => product.typeId)).toEqual([1, 2])
  })

  it('takes the first rows of the ranking, no more than the suggestion count', () => {
    const rows = Array.from({ length: OPPORTUNITY_SUGGESTION_COUNT + 3 }, (_, index) => ({ typeId: 100 + index, typeName: `Product ${index}` }))

    const { opportunities } = marginSuggestionsOf([], rows)

    expect(opportunities.map(product => product.typeId)).toEqual(rows.slice(0, OPPORTUNITY_SUGGESTION_COUNT).map(row => row.typeId))
  })

  it('leaves out of the ranking the products already listed for a project', () => {
    const { opportunities } = marginSuggestionsOf(
      [{ status: 'in_progress', items: [item(100, 'Product 0')] }],
      [{ typeId: 100, typeName: 'Product 0' }, { typeId: 101, typeName: 'Product 1' }],
    )

    expect(opportunities).toEqual([{ typeId: 101, typeName: 'Product 1' }])
  })

  it('leaves out the ranking rows without a name rather than inventing one', () => {
    const { opportunities } = marginSuggestionsOf([], [{ typeId: 100, typeName: null }, { typeId: 101, typeName: 'Product 1' }])

    expect(opportunities).toEqual([{ typeId: 101, typeName: 'Product 1' }])
  })

  it('gives nothing when there is no project and no ranking', () => {
    expect(marginSuggestionsOf([], [])).toEqual({ projectProducts: [], opportunities: [] })
  })
})
