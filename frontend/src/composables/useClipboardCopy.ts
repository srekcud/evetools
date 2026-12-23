import { i18n } from '@/i18n'
import { useAnnouncer } from '@/composables/useAnnouncer'

export function useClipboardCopy() {
  const { announce } = useAnnouncer()

  async function copyText(text: string, successMessage: string): Promise<boolean> {
    try {
      await navigator.clipboard.writeText(text)
    } catch {
      announce(i18n.global.t('common.clipboard.copyFailed'), 'assertive')
      return false
    }
    announce(successMessage)
    return true
  }

  return { copyText }
}
