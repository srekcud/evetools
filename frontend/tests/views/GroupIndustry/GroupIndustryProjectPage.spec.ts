import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { defineComponent, h, reactive } from 'vue'
import GroupIndustryProjectPage from '@/views/GroupIndustry/GroupIndustryProjectPage.vue'

const route = reactive<{ params: Record<string, string> }>({ params: { id: 'project-ishtar' } })
const mountedIds: string[] = []

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
}))

vi.mock(import('@/views/GroupIndustry/GroupIndustryDetail.vue'), () => ({
  default: defineComponent({
    setup() {
      mountedIds.push(route.params.id)
      return () => h('div', { 'data-testid': 'detail' }, route.params.id)
    },
  }),
}) as never)

enableAutoUnmount(afterEach)

beforeEach(() => {
  mountedIds.length = 0
  route.params = { id: 'project-ishtar' }
})

describe('GroupIndustryProjectPage', () => {
  it('shows the project detail of the route', async () => {
    const wrapper = mount(GroupIndustryProjectPage)
    await flushPromises()

    expect(wrapper.get('[data-testid="detail"]').text()).toBe('project-ishtar')
  })

  it('mounts the detail again, with fresh state, when the route moves to another project', async () => {
    const wrapper = mount(GroupIndustryProjectPage)
    await flushPromises()

    route.params = { id: 'project-hammerhead' }
    await flushPromises()

    expect(mountedIds).toEqual(['project-ishtar', 'project-hammerhead'])
    expect(wrapper.get('[data-testid="detail"]').text()).toBe('project-hammerhead')
  })

  it('keeps the same detail mounted while the route stays on the same project', async () => {
    mount(GroupIndustryProjectPage)
    await flushPromises()

    route.params = { id: 'project-ishtar' }
    await flushPromises()

    expect(mountedIds).toEqual(['project-ishtar'])
  })
})
