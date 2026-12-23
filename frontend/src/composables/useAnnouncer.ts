import { ref } from 'vue'

export type AnnouncementPriority = 'polite' | 'assertive'

const politeMessage = ref('')
const assertiveMessage = ref('')
const politeRevision = ref(0)
const assertiveRevision = ref(0)

export function useAnnouncer() {
  function announce(message: string, priority: AnnouncementPriority = 'polite'): void {
    if (priority === 'assertive') {
      assertiveMessage.value = message
      assertiveRevision.value++
      return
    }
    politeMessage.value = message
    politeRevision.value++
  }

  return { announce, politeMessage, assertiveMessage, politeRevision, assertiveRevision }
}
