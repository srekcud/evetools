import { ref } from 'vue'
import { useAnnouncer } from '@/composables/useAnnouncer'

export interface ToastAction {
  label: string
  run: () => void | Promise<void>
}

export interface Toast {
  id: number
  message: string
  type: 'success' | 'warning' | 'error'
  visible: boolean
  action?: ToastAction
}

export interface ToastOptions {
  action?: ToastAction
}

const AUTO_DISMISS_MS = 3500
const ACTION_AUTO_DISMISS_MS = 8000
const FADE_OUT_MS = 300

let toastCounter = 0

const toasts = ref<Toast[]>([])

export function useToast() {
  const { announce } = useAnnouncer()

  function dismissToast(id: number): void {
    const found = toasts.value.find(t => t.id === id)
    if (!found) return
    found.visible = false
    setTimeout(() => {
      toasts.value = toasts.value.filter(t => t.id !== id)
    }, FADE_OUT_MS)
  }

  function showToast(message: string, type: 'success' | 'warning' | 'error' = 'success', options: ToastOptions = {}): void {
    const id = ++toastCounter
    const toast: Toast = { id, message, type, visible: false, action: options.action }
    toasts.value.push(toast)
    announce(message, type === 'error' ? 'assertive' : 'polite')

    // Animate in
    requestAnimationFrame(() => {
      const found = toasts.value.find(t => t.id === id)
      if (found) found.visible = true
    })

    // Auto dismiss
    if (type !== 'error') {
      setTimeout(() => dismissToast(id), options.action === undefined ? AUTO_DISMISS_MS : ACTION_AUTO_DISMISS_MS)
    }
  }

  return {
    toasts,
    showToast,
    dismissToast,
  }
}
