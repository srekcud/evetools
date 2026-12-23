import { ref } from 'vue'

export type AnnouncementPriority = 'polite' | 'assertive'

const politeMessage = ref('')
const assertiveMessage = ref('')
const politeRevision = ref(0)
const assertiveRevision = ref(0)

export function useAnnouncer() {
  function announce(_message: string, _priority: AnnouncementPriority = 'polite'): void {}

  return { announce, politeMessage, assertiveMessage, politeRevision, assertiveRevision }
}
