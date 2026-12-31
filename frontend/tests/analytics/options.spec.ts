import { describe, expect, it } from 'vitest'
import { posthogOptions } from '@/analytics/options'

const noSessionRecording = {}
const keepEvent = (event: unknown) => event as never

describe('posthogOptions', () => {
  it('keeps the given api_host', () => {
    expect(posthogOptions('/ingest', keepEvent, noSessionRecording).api_host).toBe('/ingest')
    expect(posthogOptions('https://example.test', keepEvent, noSessionRecording).api_host).toBe('https://example.test')
  })

  it('points the links to the PostHog interface at the EU cloud whatever the api_host', () => {
    expect(posthogOptions('/ingest', keepEvent, noSessionRecording).ui_host).toBe('https://eu.posthog.com')
    expect(posthogOptions('https://example.test', keepEvent, noSessionRecording).ui_host).toBe('https://eu.posthog.com')
  })

  it('keeps the privacy defaults next to it', () => {
    const options = posthogOptions('/ingest', keepEvent, noSessionRecording)

    expect(options.person_profiles).toBe('identified_only')
    expect(options.autocapture).toBe(false)
  })
})
