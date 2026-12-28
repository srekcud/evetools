import { watch } from 'vue'
import { createI18n } from 'vue-i18n'
import type fr from './locales/fr.json'

const MESSAGE_LOADERS = {
  fr: () => import('./locales/fr.json'),
  en: () => import('./locales/en.json'),
}

type MessageLanguage = keyof typeof MESSAGE_LOADERS

const DEFAULT_LANGUAGE: MessageLanguage = 'fr'

const requestedLocale = localStorage.getItem('locale') ||
  (navigator.language.startsWith('fr') ? 'fr' : 'en')

const savedLocale = requestedLocale in MESSAGE_LOADERS ? requestedLocale as MessageLanguage : DEFAULT_LANGUAGE

export const i18n = createI18n<[typeof fr], MessageLanguage, false>({
  legacy: false,
  locale: savedLocale,
  fallbackLocale: DEFAULT_LANGUAGE,
  messages: {} as Record<MessageLanguage, typeof fr>
})

export function hasLocaleMessages(language: MessageLanguage): boolean {
  return Object.keys(i18n.global.getLocaleMessage(language)).length > 0
}

export async function loadLocaleMessages(language: MessageLanguage): Promise<void> {
  if (hasLocaleMessages(language)) return
  const messages = await MESSAGE_LOADERS[language]()
  i18n.global.setLocaleMessage(language, messages.default)
}

document.documentElement.lang = savedLocale

watch(i18n.global.locale, (language) => {
  document.documentElement.lang = language
}, { flush: 'sync' })
