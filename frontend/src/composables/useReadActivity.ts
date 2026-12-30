import { readonly, ref, watch } from 'vue'

const pendingReadCount = ref(0)
const pendingLightReadCount = ref(0)

export async function trackRead<T>(read: () => Promise<T>, { heavy = false }: { heavy?: boolean } = {}): Promise<T> {
  pendingReadCount.value++
  if (!heavy) pendingLightReadCount.value++
  try {
    return await read()
  } finally {
    pendingReadCount.value--
    if (!heavy) pendingLightReadCount.value--
  }
}

export async function untilLightReadsAnswered(maxWaitMs: number): Promise<void> {
  await Promise.resolve()
  return new Promise((resolve) => {
    const stopWatching = watch(pendingLightReadCount, (count) => {
      if (count === 0) release()
    })
    const giveUp = setTimeout(release, maxWaitMs)

    function release(): void {
      stopWatching()
      clearTimeout(giveUp)
      resolve()
    }

    if (pendingLightReadCount.value === 0) release()
  })
}

export function useReadActivity() {
  return { pendingReadCount: readonly(pendingReadCount) }
}
