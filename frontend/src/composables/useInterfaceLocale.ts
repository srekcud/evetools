import { useI18n } from 'vue-i18n'
import { hasLocaleMessages, loadLocaleMessages } from '@/i18n'

export type InterfaceLocale = 'fr' | 'en'

export const LOCALE_STORAGE_KEY = 'locale'

export function useInterfaceLocale() {
  const { locale } = useI18n()

  function setLocale(language: InterfaceLocale): void {
    localStorage.setItem(LOCALE_STORAGE_KEY, language)
    if (hasLocaleMessages(language)) {
      locale.value = language
      return
    }
    loadLocaleMessages(language)
      .then(() => {
        if (localStorage.getItem(LOCALE_STORAGE_KEY) === language) locale.value = language
      })
      .catch((error: unknown) => console.error('Failed to load the interface language:', error))
  }

  return { locale, setLocale }
}
