import { forgetKeptMemory } from '@/services/keptAnswers'
import { forgetPendingReads } from '@/services/pendingReads'

beforeEach(() => {
  forgetPendingReads()
  forgetKeptMemory()
})
