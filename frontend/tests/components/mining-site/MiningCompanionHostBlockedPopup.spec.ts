import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import MiningCompanionHost from '@/components/mining-site/MiningCompanionHost.vue'
import { useToast } from '@/composables/useToast'
import { useMiningCompanionStore } from '@/stores/miningCompanion'
import { i18nFor } from '../../views/MiningSite/miningSiteFixtures'

const { router } = vi.hoisted(() => ({ router: { push: vi.fn(), replace: vi.fn() } }))

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => ({ params: {}, query: {} })) as never,
  useRouter: (() => router) as never,
}))

enableAutoUnmount(afterEach)

describe('MiningCompanionHost blocked popup', () => {
  it('warns about a popup refused before the host was mounted', () => {
    const pinia = createPinia()
    setActivePinia(pinia)
    const i18n = i18nFor('en')
    const { toasts } = useToast()
    toasts.value = []
    useMiningCompanionStore().notice = 'miningCompanion.notices.popupBlocked'

    mount(MiningCompanionHost, { global: { plugins: [pinia, i18n] } })

    expect(toasts.value.map(toast => toast.message)).toEqual([i18n.global.t('miningCompanion.notices.popupBlocked')])
  })

  it('stays silent when no notice is waiting', () => {
    const pinia = createPinia()
    setActivePinia(pinia)
    const { toasts } = useToast()
    toasts.value = []

    mount(MiningCompanionHost, { global: { plugins: [pinia, i18nFor('en')] } })

    expect(toasts.value).toEqual([])
  })
})
