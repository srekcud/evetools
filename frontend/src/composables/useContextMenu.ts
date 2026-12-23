import { ref, onMounted, onUnmounted } from 'vue'

interface CloseMenuOptions {
  restoreFocus?: boolean
}

/**
 * Generic composable for managing context menus with click-outside handling.
 */
export function useContextMenu() {
  const menuPosition = ref({ x: 0, y: 0 })
  const activeMenuId = ref<string | null>(null)
  let focusReturnTarget: HTMLElement | null = null

  function isKeyboardTriggered(event: MouseEvent): boolean {
    return event.clientX === 0 && event.clientY === 0 && event.currentTarget instanceof HTMLElement
  }

  function rememberFocusReturnTarget(event: MouseEvent): void {
    const focused = document.activeElement
    if (focused instanceof HTMLElement && focused !== document.body) {
      focusReturnTarget = focused
      return
    }
    focusReturnTarget = event.currentTarget instanceof HTMLElement ? event.currentTarget : null
  }

  function openMenu(id: string, event: MouseEvent, menuWidth = 224, menuHeight = 220) {
    const padding = 8

    let anchorX = event.clientX
    let anchorTop = event.clientY
    let anchorBottom = event.clientY
    if (isKeyboardTriggered(event)) {
      const rect = (event.currentTarget as HTMLElement).getBoundingClientRect()
      anchorX = rect.left
      anchorTop = rect.top
      anchorBottom = rect.bottom
    }

    let x = anchorX
    let y = anchorBottom + padding

    if (x + menuWidth > window.innerWidth - padding) {
      x = window.innerWidth - menuWidth - padding
    }
    if (x < padding) {
      x = padding
    }
    if (y + menuHeight > window.innerHeight - padding) {
      y = anchorTop - menuHeight - padding
    }
    if (y < padding) {
      y = padding
    }

    rememberFocusReturnTarget(event)
    menuPosition.value = { x, y }
    activeMenuId.value = id
  }

  function closeMenu(options: CloseMenuOptions = {}) {
    activeMenuId.value = null
    if (options.restoreFocus === true) {
      focusReturnTarget?.focus()
    }
  }

  function handleClickOutside(event: MouseEvent) {
    const target = event.target as HTMLElement
    if (!target.closest('.entry-menu') && !target.closest('.entry-row')) {
      closeMenu()
    }
  }

  function handleEscape(event: KeyboardEvent) {
    if (event.key === 'Escape' && activeMenuId.value !== null) {
      closeMenu({ restoreFocus: true })
    }
  }

  onMounted(() => {
    document.addEventListener('click', handleClickOutside)
    document.addEventListener('keydown', handleEscape)
  })

  onUnmounted(() => {
    document.removeEventListener('click', handleClickOutside)
    document.removeEventListener('keydown', handleEscape)
  })

  return {
    menuPosition,
    activeMenuId,
    openMenu,
    closeMenu,
  }
}
