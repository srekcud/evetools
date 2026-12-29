import { nextTick, ref } from 'vue'
import { useLastKnownCount } from '@/composables/useLastKnownCount'
import { forgetAllAnswers } from '@/services/keptAnswers'

const KEY = 'workshop-projects'

beforeEach(() => {
  localStorage.setItem('jwt_token', 'token-a')
})

afterEach(() => {
  forgetAllAnswers()
  localStorage.clear()
})

describe('last known count', () => {
  it('is unknown before any answer has been seen', () => {
    expect(useLastKnownCount(KEY, () => 0).value).toBeUndefined()
  })

  it('follows the latest non-empty answer and survives a new page load of the same session', async () => {
    const count = ref(0)
    const lastKnown = useLastKnownCount(KEY, () => count.value)

    count.value = 12
    await nextTick()
    count.value = 0
    await nextTick()

    expect(lastKnown.value).toBe(12)
    expect(useLastKnownCount(KEY, () => 0).value).toBe(12)
  })

  it('keeps each screen apart', async () => {
    useLastKnownCount('assets-locations', () => 4)

    expect(useLastKnownCount('assets-types', () => 0).value).toBeUndefined()
  })

  it('is forgotten for another session token', () => {
    useLastKnownCount(KEY, () => 7)
    localStorage.setItem('jwt_token', 'token-b')

    expect(useLastKnownCount(KEY, () => 0).value).toBeUndefined()
  })
})
