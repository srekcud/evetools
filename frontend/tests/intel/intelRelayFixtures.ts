import { NOW_MS } from './intelFixtures'

export const RELAY_ENDPOINT = '/intel/relay/reports'

export type ServerRelayPayload = {
  solarSystemId: number
  solarSystemName: string
  status: 'hostile' | 'clear'
  hostileCount: number | null
  pilots: string[]
  ships: string[]
  channel: string
  at: number
}

export function relayedPayloadOf(solarSystemId: number, solarSystemName: string, ageMs: number): ServerRelayPayload {
  return {
    solarSystemId,
    solarSystemName,
    status: 'hostile',
    hostileCount: 2,
    pilots: ['Ilsa Verhoeven'],
    ships: ['Loki'],
    channel: 'delve.intel',
    at: NOW_MS - ageMs,
  }
}

export function sentBodyOf(call: unknown[]): { reports: { solarSystemId: number; at: number }[] } {
  const options = call[1] as { method?: string; body?: string }
  expect(options.method).toBe('POST')
  return JSON.parse(options.body as string)
}
