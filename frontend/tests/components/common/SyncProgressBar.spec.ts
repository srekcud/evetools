import { mount } from '@vue/test-utils'
import SyncProgressBar from '@/components/common/SyncProgressBar.vue'

const LABEL = 'Syncing character assets'

function mountBar(progress: number | null) {
  return mount(SyncProgressBar, { props: { progress, label: LABEL } })
}

describe('SyncProgressBar', () => {
  it('is a labelled progressbar from 0 to 100 reporting the current progress', () => {
    const bar = mountBar(40).get('[role="progressbar"]')

    expect({
      label: bar.attributes('aria-label'),
      min: bar.attributes('aria-valuemin'),
      max: bar.attributes('aria-valuemax'),
      now: bar.attributes('aria-valuenow'),
    }).toEqual({ label: LABEL, min: '0', max: '100', now: '40' })
  })

  it('is indeterminate, with no current value, while the progress is unknown', () => {
    const bar = mountBar(null).get('[role="progressbar"]')

    expect(bar.attributes('aria-valuenow')).toBeUndefined()
  })

  it('draws a fill as wide as the progress', () => {
    const fill = mountBar(40).get('[data-testid="sync-progress-fill"]')

    expect(fill.attributes('style')).toContain('width: 40%')
  })

  it('clamps a fill above 100 or below 0 into the bar', () => {
    const widths = [150, -20].map(progress => mountBar(progress).get('[data-testid="sync-progress-fill"]').attributes('style'))

    expect(widths).toEqual([expect.stringContaining('width: 100%'), expect.stringContaining('width: 0%')])
  })
})
