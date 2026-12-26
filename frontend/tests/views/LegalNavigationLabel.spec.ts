import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import Legal from '@/views/Legal.vue'
import { messagesFor } from '../startupRefreshHarness'

enableAutoUnmount(afterEach)

async function navigationLabels(locale: 'en' | 'fr') {
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/login', component: { template: '<div />' } }] })
  await router.push('/login')
  const wrapper = mount(Legal, { global: { plugins: [createPinia(), router, messagesFor(locale)] } })
  return wrapper.findAll('nav').map(navigation => navigation.attributes('aria-label'))
}

describe('Legal page landmarks', () => {
  it('names its section navigation in English', async () => {
    expect(await navigationLabels('en')).toEqual(['Legal sections'])
  })

  it('names its section navigation in French', async () => {
    expect(await navigationLabels('fr')).toEqual(['Sections des mentions légales'])
  })
})
