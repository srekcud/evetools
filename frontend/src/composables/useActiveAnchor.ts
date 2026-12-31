import { nextTick, onBeforeUnmount, onMounted, ref, watch, type Ref } from 'vue'

const VIEWPORT_MARGIN = '-80px 0px -60% 0px'

export function useActiveAnchor(ids: Readonly<Ref<readonly string[]>>) {
  const activeId = ref<string | null>(null)
  const onScreen = new Set<string>()
  let observer: IntersectionObserver | null = null

  function firstOnScreen(): string | null {
    return ids.value.find(id => onScreen.has(id)) ?? null
  }

  function observeAll(): void {
    if (observer === null) return
    observer.disconnect()
    onScreen.clear()
    for (const id of ids.value) {
      const element = document.getElementById(id)
      if (element !== null) observer.observe(element)
    }
  }

  function activate(id: string): void {
    activeId.value = id
  }

  onMounted(() => {
    if (typeof IntersectionObserver === 'undefined') return
    observer = new IntersectionObserver(entries => {
      for (const entry of entries) {
        if (entry.isIntersecting) onScreen.add(entry.target.id)
        else onScreen.delete(entry.target.id)
      }
      const visible = firstOnScreen()
      if (visible !== null) activeId.value = visible
    }, { rootMargin: VIEWPORT_MARGIN })
    observeAll()
  })

  watch(ids, () => { void nextTick(observeAll) })

  onBeforeUnmount(() => observer?.disconnect())

  return { activeId, activate }
}
