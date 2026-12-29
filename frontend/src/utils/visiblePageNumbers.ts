export type VisiblePage = number | '...'

const MAX_PAGES_WITHOUT_GAP = 7
const LEADING_PAGES_BEFORE_GAP = 3
const TRAILING_PAGES_BEFORE_GAP = 2

export function visiblePageNumbers(current: number, total: number): VisiblePage[] {
  const pages: VisiblePage[] = []

  if (total <= MAX_PAGES_WITHOUT_GAP) {
    for (let i = 1; i <= total; i++) pages.push(i)
  } else {
    pages.push(1)
    if (current > LEADING_PAGES_BEFORE_GAP) pages.push('...')
    const start = Math.max(2, current - 1)
    const end = Math.min(total - 1, current + 1)
    for (let i = start; i <= end; i++) pages.push(i)
    if (current < total - TRAILING_PAGES_BEFORE_GAP) pages.push('...')
    pages.push(total)
  }
  return pages
}
