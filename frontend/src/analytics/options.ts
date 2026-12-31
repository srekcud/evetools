import { exceptionAutocapture } from '@/analytics/exceptions'
import type { BeforeSendFn, PostHogConfig, SessionRecordingOptions } from 'posthog-js'

const POSTHOG_UI_HOST = 'https://eu.posthog.com'

export function posthogOptions(apiHost: string, beforeSend: BeforeSendFn, sessionRecording: SessionRecordingOptions): Partial<PostHogConfig> {
  return {
    api_host: apiHost,
    ui_host: POSTHOG_UI_HOST,
    before_send: beforeSend,
    person_profiles: 'identified_only',
    persistence: 'localStorage',
    autocapture: false,
    capture_pageview: false,
    capture_pageleave: false,
    capture_heatmaps: false,
    capture_dead_clicks: false,
    capture_performance: false,
    capture_exceptions: exceptionAutocapture(),
    rageclick: false,
    disable_session_recording: false,
    enable_recording_console_log: false,
    session_recording: sessionRecording,
    disable_surveys: true,
    disable_product_tours: true,
    disable_conversations: true,
    disable_web_experiments: true,
    advanced_disable_feature_flags: true,
    save_referrer: false,
    save_campaign_params: false,
    disable_capture_url_hashes: true,
  }
}
