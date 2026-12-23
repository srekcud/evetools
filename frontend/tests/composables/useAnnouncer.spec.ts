import { useAnnouncer } from '@/composables/useAnnouncer'

describe('useAnnouncer', () => {
  it('announces politely by default and leaves the assertive region alone', () => {
    const announcer = useAnnouncer()
    const assertiveBefore = announcer.assertiveRevision.value

    announcer.announce('Industry jobs sync finished.')

    expect({
      polite: announcer.politeMessage.value,
      assertiveRevisionMoved: announcer.assertiveRevision.value !== assertiveBefore,
    }).toEqual({ polite: 'Industry jobs sync finished.', assertiveRevisionMoved: false })
  })

  it('announces assertively without touching the polite region', () => {
    const announcer = useAnnouncer()
    announcer.announce('Quiet sentence')
    const politeRevisionBefore = announcer.politeRevision.value

    announcer.announce('Save failed', 'assertive')

    expect({
      assertive: announcer.assertiveMessage.value,
      polite: announcer.politeMessage.value,
      politeRevisionMoved: announcer.politeRevision.value !== politeRevisionBefore,
    }).toEqual({ assertive: 'Save failed', polite: 'Quiet sentence', politeRevisionMoved: false })
  })

  it('bumps the revision when the same sentence is announced twice so it is read again', () => {
    const announcer = useAnnouncer()
    announcer.announce('Project saved')
    const firstRevision = announcer.politeRevision.value

    announcer.announce('Project saved')

    expect(announcer.politeRevision.value).toBeGreaterThan(firstRevision)
  })
})
