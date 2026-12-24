import { createApp, nextTick } from 'vue'
import { createPinia, setActivePinia, type Pinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { apiRequest } from '@/services/api'
import { useFormatters } from '@/composables/useFormatters'
import { useAuthStore } from '@/stores/auth'
import { useSyncStore } from '@/stores/sync'
import type { User } from '@/types'

export const STARTUP_REFRESH_ENDPOINT = '/me/startup-refresh'

export interface StartupSyncAnswer {
  syncType: string
  status: 'started' | 'up_to_date' | 'unavailable'
  expected: number
  lastReadAt: string | null
}

class FakeEventSource {
  static readonly CLOSED = 2
  static instances: FakeEventSource[] = []

  readyState = 1
  onopen: (() => void) | null = null
  onmessage: ((event: MessageEvent) => void) | null = null
  onerror: ((event: Event) => void) | null = null

  constructor(readonly url: string) {
    FakeEventSource.instances.push(this)
  }

  close(): void {
    this.readyState = FakeEventSource.CLOSED
  }
}

export function installMercure(): Pinia {
  FakeEventSource.instances = []
  vi.stubGlobal('EventSource', FakeEventSource)
  vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({
    token: 'mercure-jwt',
    topics: ['/user/00000000-0000-4000-8000-000000149600/sync/character-assets'],
    hubUrl: '/.well-known/mercure',
  }), { status: 200 })))
  const pinia = createPinia()
  setActivePinia(pinia)
  return pinia
}

export async function connectedSyncStore() {
  const authStore = useAuthStore()
  authStore.token = 'test-token'
  authStore.user = {
    id: '00000000-0000-4000-8000-000000149600',
    authStatus: 'valid',
    mainCharacter: null,
    characters: [],
    corporationId: 98000149,
    corporationName: 'Castell Extraction',
  } as User

  const syncStore = useSyncStore()
  await vi.waitFor(() => expect(FakeEventSource.instances.length).toBeGreaterThan(0))
  FakeEventSource.instances[FakeEventSource.instances.length - 1].onopen?.()

  return syncStore
}

export function openedEventSources(): number {
  return FakeEventSource.instances.length
}

export async function receiveSyncEvent(syncType: string, status: 'started' | 'in_progress' | 'completed' | 'error', progress: number | null = null): Promise<void> {
  const message = { syncType, status, progress, message: null, data: null, timestamp: '2026-12-21T08:00:00+00:00' }
  FakeEventSource.instances[FakeEventSource.instances.length - 1].onmessage?.(new MessageEvent('message', { data: JSON.stringify(message) }))
  await nextTick()
}

export async function receiveRawMercureMessage(message: object): Promise<void> {
  FakeEventSource.instances[FakeEventSource.instances.length - 1].onmessage?.(new MessageEvent('message', { data: JSON.stringify(message) }))
  await nextTick()
}

export function answerStartupRefresh(syncs: StartupSyncAnswer[], applies = true): void {
  vi.mocked(apiRequest).mockResolvedValue({ applies, syncs })
}

export function sync(syncType: string, status: StartupSyncAnswer['status'], expected: number, lastReadAt: string | null): StartupSyncAnswer {
  return { syncType, status, expected, lastReadAt }
}

export function messagesFor(locale: 'en' | 'fr') {
  return createI18n({ legacy: false, locale, messages: { en, fr } })
}

export function formatLikeTheApp(dateStr: string, locale: 'en' | 'fr'): string {
  let formatted = ''
  const app = createApp({ setup: () => { formatted = useFormatters().formatDateTime(dateStr); return () => null } })
  app.use(messagesFor(locale))
  app.mount(document.createElement('div'))
  app.unmount()
  return formatted
}
