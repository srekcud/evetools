import type { BeforeSendFn, PostHogConfig } from 'posthog-js'

export function posthogOptions(apiHost: string, beforeSend: BeforeSendFn): Partial<PostHogConfig> {
  return {
    api_host: apiHost,
    before_send: beforeSend,
    person_profiles: 'identified_only',
    persistence: 'localStorage',
    autocapture: false,
    capture_pageview: false,
    capture_pageleave: false,
    capture_heatmaps: false,
    capture_dead_clicks: false,
    capture_performance: false,
    capture_exceptions: false,
    rageclick: false,
    disable_session_recording: true,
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
