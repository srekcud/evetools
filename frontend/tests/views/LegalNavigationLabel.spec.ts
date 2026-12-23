import { mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import Legal from '@/views/Legal.vue'

describe('Legal page landmarks', () => {
  it('names its section navigation', async () => {
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/login', component: { template: '<div />' } }] })
    await router.push('/login')
    const wrapper = mount(Legal, { global: { plugins: [router] } })

    const navigations = wrapper.findAll('nav').map(navigation => navigation.attributes('aria-label'))

    expect(navigations).toEqual(['Legal sections'])
  })
})
