import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import LegalFooter from '@/components/LegalFooter.vue'
import { messagesFor } from '../startupRefreshHarness'

enableAutoUnmount(afterEach)

async function mountFooter(locale: 'en' | 'fr') {
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { template: '<div />' } }, { path: '/legal', component: { template: '<div />' } }] })
  await router.push('/')
  return mount(LegalFooter, { global: { plugins: [router, messagesFor(locale)] } })
}

function footerOf(wrapper: Awaited<ReturnType<typeof mountFooter>>) {
  return {
    text: wrapper.get('footer').text(),
    links: wrapper.findAll('a').map(link => [link.attributes('href'), link.text()]),
  }
}

describe('LegalFooter', () => {
  it('reads the notice and the links in English', async () => {
    const footer = footerOf(await mountFooter('en'))

    expect(footer.text).toContain('All EVE-related materials are property of CCP Games.')
    expect(footer.links).toEqual([['/legal#legal-notice', 'Legal Notice'], ['/legal#privacy-policy', 'Privacy Policy'], ['/legal#ccp-disclaimer', 'CCP Disclaimer'], ['https://github.com/srekcud/evetools', 'Open source on GitHub']])
  })

  it('reads the notice and the links in French, towards the same anchors', async () => {
    const footer = footerOf(await mountFooter('fr'))

    expect(footer.text).toContain('Tout le contenu lié à EVE est la propriété de CCP Games.')
    expect(footer.links).toEqual([['/legal#legal-notice', 'Mentions légales'], ['/legal#privacy-policy', 'Politique de confidentialité'], ['/legal#ccp-disclaimer', 'Avertissement CCP'], ['https://github.com/srekcud/evetools', 'Open source on GitHub']])
  })
})
