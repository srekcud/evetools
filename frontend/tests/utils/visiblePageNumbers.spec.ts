import { visiblePageNumbers } from '@/utils/visiblePageNumbers'

describe('visiblePageNumbers', () => {
  it('lists every page while there are seven or fewer', () => {
    expect(visiblePageNumbers(1, 7)).toEqual([1, 2, 3, 4, 5, 6, 7])
  })

  it('shows a gap only after the window near the first pages', () => {
    expect(visiblePageNumbers(1, 20)).toEqual([1, 2, '...', 20])
  })

  it('shows a gap on both sides in the middle of a long list', () => {
    expect(visiblePageNumbers(10, 20)).toEqual([1, '...', 9, 10, 11, '...', 20])
  })

  it('shows a gap only before the window near the last pages', () => {
    expect(visiblePageNumbers(20, 20)).toEqual([1, '...', 19, 20])
  })
})
