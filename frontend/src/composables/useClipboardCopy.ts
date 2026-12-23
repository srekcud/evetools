import { i18n } from '@/i18n'
import { useToast } from '@/composables/useToast'

export function useClipboardCopy() {
  const { showToast } = useToast()

  async function copyText(text: string, successMessage: string): Promise<boolean> {
    try {
      await navigator.clipboard.writeText(text)
    } catch {
      showToast(i18n.global.t('common.clipboard.copyFailed'), 'error')
      return false
    }
    showToast(successMessage, 'success')
    return true
  }

  return { copyText }
}
