import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import Admin from '@/views/Admin.vue'
import { apiRequest } from '@/services/api'

vi.mock('@/services/api', () => ({ apiRequest: vi.fn() }))

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => ({ query: {} })) as never,
  useRouter: vi.fn(() => ({ replace: vi.fn(), push: vi.fn() })) as never,
}))

const ACTION_FEEDBACK = '[role="status"][data-action-feedback]'
const STATS_PATH = '/admin/stats'
const ACTION_PATH_PREFIX = '/admin/actions/'
const STATS_FAILURE = 'Statistics are unavailable'
const SUCCESS_MESSAGE = 'Action accepted'
const FAILURE_MESSAGE = 'Backend refused the action'

const apiRequestMock = vi.mocked(apiRequest)

function respondToApi(options: { statsFail: boolean; actionResponse?: { success: boolean; message: string } }): void {
  apiRequestMock.mockImplementation(async (path: string) => {
    if (path === '/admin/access') return { hasAccess: true, characterName: null }
    if (path === STATS_PATH && options.statsFail) throw new Error(STATS_FAILURE)
    if (path === '/admin/queues') return { queues: { async: 0, failed: 0 } }
    if (path === '/admin/status') return { level: 'ok', rules: [] }
    if (path.startsWith(ACTION_PATH_PREFIX)) return options.actionResponse
    return {}
  })
}

async function mountAdmin(): Promise<VueWrapper> {
  const wrapper = mount(Admin, {
    global: {
      plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })],
      stubs: {
        teleport: true,
        MainLayout: { template: '<div><slot /></div>' },
        AdminKpiGrid: true,
        SchedulerHealthTable: true,
        AdminChartsGrid: true,
        PveCorpRevenue: true,
        FailedMessagesCard: true,
      },
    },
  })
  await flushPromises()
  return wrapper
}

async function clickRetryFailedAction(wrapper: VueWrapper): Promise<void> {
  const button = wrapper.findAll('button').find(candidate => candidate.text() === en.admin.actions.retryFailed)
  if (!button) throw new Error('Retry failed button not found')
  await button.trigger('click')
  await flushPromises()
}

function statsCalls(): number {
  return apiRequestMock.mock.calls.filter(([path]) => path === STATS_PATH).length
}

enableAutoUnmount(afterEach)

describe('Admin feedback announcements', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    apiRequestMock.mockReset()
  })

  it('announces a load failure as an alert with a retry button that reloads the data', async () => {
    respondToApi({ statsFail: true })
    const wrapper = await mountAdmin()

    const alert = wrapper.get('[role="alert"]')
    expect(alert.text()).toContain(STATS_FAILURE)
    const callsBeforeRetry = statsCalls()

    await alert.get('button').trigger('click')
    await flushPromises()

    expect({ label: alert.get('button').text(), reloaded: statsCalls() > callsBeforeRetry })
      .toEqual({ label: en.common.actions.retry, reloaded: true })
  })

  it('keeps an empty status container ready before any action runs', async () => {
    respondToApi({ statsFail: false })
    const wrapper = await mountAdmin()

    expect(wrapper.get(ACTION_FEEDBACK).text()).toBe('')
  })

  it('announces a successful action in the status container', async () => {
    respondToApi({ statsFail: false, actionResponse: { success: true, message: SUCCESS_MESSAGE } })
    const wrapper = await mountAdmin()

    await clickRetryFailedAction(wrapper)

    expect({ status: wrapper.get(ACTION_FEEDBACK).text(), alerts: wrapper.findAll('[role="alert"]').length })
      .toEqual({ status: SUCCESS_MESSAGE, alerts: 0 })
  })

  it('announces a failed action as an alert outside the status container', async () => {
    respondToApi({ statsFail: false, actionResponse: { success: false, message: FAILURE_MESSAGE } })
    const wrapper = await mountAdmin()

    await clickRetryFailedAction(wrapper)

    expect({ alert: wrapper.get('[role="alert"]').text(), status: wrapper.get(ACTION_FEEDBACK).text() })
      .toEqual({ alert: FAILURE_MESSAGE, status: '' })
  })
})
