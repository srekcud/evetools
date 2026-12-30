import { ref, watch, type Ref } from 'vue'

export function useStayOnceWanted(isWanted: () => boolean): Ref<boolean> {
  const wasWanted = ref(false)
  watch(isWanted, (wanted) => {
    if (wanted) wasWanted.value = true
  }, { immediate: true })
  return wasWanted
}
