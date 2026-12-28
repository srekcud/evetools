import { mount } from '@vue/test-utils'
import ProjectPlanBanner from '@/components/group-industry/ProjectPlanBanner.vue'
import { i18n } from '@/i18n'

type Props = InstanceType<typeof ProjectPlanBanner>['$props']

function bannerOf(props: Props) {
  i18n.global.locale.value = 'en'
  return mount(ProjectPlanBanner, { props, global: { plugins: [i18n] } })
}

const BANNER = '[data-testid="project-plan-banner"]'
const REVIEW = '[data-testid="project-plan-review"]'

describe('project plan computation banner', () => {
  it('says nothing when the plan is ready', () => {
    expect(bannerOf({ status: 'ready', error: null, canReview: true }).find(BANNER).exists()).toBe(false)
  })

  it('announces the computation and that the project is read-only', () => {
    const banner = bannerOf({ status: 'computing', error: null, canReview: true })

    expect(banner.find(BANNER).text()).toContain('Plan being computed.')
    expect(banner.find(BANNER).text()).toContain('The project is read-only, the page updates by itself.')
    expect(banner.find(BANNER).attributes('role')).toBe('status')
    expect(banner.find(REVIEW).exists()).toBe(false)
  })

  it('shows the failure with the server reason and offers to review the setup', async () => {
    const banner = bannerOf({ status: 'failed', error: 'The plan is too large.', canReview: true })

    expect(banner.find(BANNER).text()).toContain('The plan computation failed.')
    expect(banner.find(BANNER).text()).toContain('No setting was applied. The plan is too large.')
    expect(banner.find(BANNER).attributes('role')).toBe('alert')
    await banner.find(REVIEW).trigger('click')
    expect(banner.emitted('review')).toHaveLength(1)
  })

  it('keeps the review action for those who may run the setup, without a reason when there is none', () => {
    const banner = bannerOf({ status: 'failed', error: null, canReview: false })

    expect(banner.find(BANNER).text()).toContain('No setting was applied.')
    expect(banner.find(REVIEW).exists()).toBe(false)
  })
})
