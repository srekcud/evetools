import { inject, onBeforeUnmount, onMounted, provide, ref, type InjectionKey, type Ref } from 'vue'
import { SKELETON_REVEAL_DELAY_MS } from '@/utils/skeleton'

const revealKey: InjectionKey<Ref<boolean>> = Symbol('skeletonReveal')

export function provideSkeletonReveal(): Ref<boolean> {
  const isRevealed = ref(false)
  let revealTimer: ReturnType<typeof setTimeout> | undefined

  onMounted(() => {
    revealTimer = setTimeout(() => {
      isRevealed.value = true
    }, SKELETON_REVEAL_DELAY_MS)
  })
  onBeforeUnmount(() => clearTimeout(revealTimer))

  provide(revealKey, isRevealed)
  return isRevealed
}

export function injectSkeletonReveal(): Ref<boolean> {
  return inject(revealKey, ref(true))
}
