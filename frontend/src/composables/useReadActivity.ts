import { readonly, ref } from 'vue'

const pendingReadCount = ref(0)

export async function trackRead<T>(read: () => Promise<T>): Promise<T> {
  pendingReadCount.value++
  try {
    return await read()
  } finally {
    pendingReadCount.value--
  }
}

export function useReadActivity() {
  return { pendingReadCount: readonly(pendingReadCount) }
}
