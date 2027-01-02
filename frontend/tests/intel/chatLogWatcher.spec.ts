import { ChatLogWatcher, type ChannelReport, type ChatChannel, type PreviewLine } from '@/intel/chatLogWatcher'
import { createFakeChatLogFile, createFakeDirectory, K7_MDS, TEST_SHIPS, TEST_SYSTEMS } from './chatLogFixtures'

const HEADER = [
  '---------------------------------------------------------------',
  '  Channel ID:      player_123',
  '  Channel Name:    CHANNEL',
  '  Listener:        Dras Okoye',
  '---------------------------------------------------------------',
  '',
].join('\r\n')

const OLDER_MODIFIED = Date.UTC(2026, 11, 23, 21, 3, 0)
const NEWER_MODIFIED = Date.UTC(2026, 11, 23, 21, 4, 30)
const NOW = Date.UTC(2026, 11, 23, 21, 5, 0)

function collect(chosen: string[], files: ReturnType<typeof createFakeChatLogFile>[]) {
  const channels: ChatChannel[][] = []
  const reports: ChannelReport[] = []
  const previews: PreviewLine[] = []
  const watcher = new ChatLogWatcher({
    directory: createFakeDirectory(files, ['archive']),
    systems: TEST_SYSTEMS,
    ships: TEST_SHIPS,
    chosenChannels: () => chosen,
    onChannels: found => channels.push(found),
    onReports: batch => reports.push(...batch),
    onPreview: lines => previews.push(...lines),
  })
  return { watcher, channels, reports, previews }
}

describe('chat log watcher', () => {
  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(NOW)
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('reads only the most recent file of each chosen channel, never Local, and lists unchosen channels without reading them', async () => {
    const olderIntel = createFakeChatLogFile(
      'aldarin.intel_20261223_210000_1.txt',
      `${HEADER.replace('CHANNEL', 'aldarin.intel')}\r\n[ 2026.12.23 21:03:00 ] Old Guy > MJ-5F9 4 old report\r\n`,
      OLDER_MODIFIED,
    )
    const newerIntel = createFakeChatLogFile(
      'aldarin.intel_20261223_220000_2.txt',
      `${HEADER.replace('CHANNEL', 'aldarin.intel')}\r\n[ 2026.12.23 21:04:05 ] Dras Okoye > K7-MDS Vex Arden Moru Tal +1 sabre loki\r\n`,
      NEWER_MODIFIED,
    )
    const local = createFakeChatLogFile(
      'Local_20261223_220000_3.txt',
      `${HEADER.replace('CHANNEL', 'Local')}\r\n[ 2026.12.23 21:04:10 ] Pilot Local > K7-MDS Zed Quo\r\n`,
      NEWER_MODIFIED,
    )
    const unchosen = createFakeChatLogFile(
      'other.intel_20261223_220000_4.txt',
      `${HEADER.replace('CHANNEL', 'other.intel')}\r\n[ 2026.12.23 21:04:20 ] Bel Torin > MJ-5F9 2\r\n`,
      NEWER_MODIFIED,
    )
    const { watcher, channels, reports } = collect(['aldarin.intel', 'Local'], [olderIntel, newerIntel, local, unchosen])

    await watcher.poll()

    expect(reports.map(report => report.system.name)).toEqual(['K7-MDS'])
    expect(olderIntel.slice).not.toHaveBeenCalled()
    expect(local.slice).not.toHaveBeenCalled()
    expect(unchosen.slice).not.toHaveBeenCalled()
    const lastChannels = channels[channels.length - 1]
    expect(lastChannels.find(channel => channel.name === 'other.intel')).toEqual({
      name: 'other.intel',
      lastModified: NEWER_MODIFIED,
      linesRead: 0,
    })
    expect(lastChannels.find(channel => channel.name === 'aldarin.intel')).toMatchObject({
      lastModified: NEWER_MODIFIED,
    })
    expect(lastChannels.find(channel => channel.name === 'aldarin.intel')?.linesRead).toBeGreaterThan(0)
  })

  it('publishes reports with channel, reporter and time and previews a line without a system with no report', async () => {
    const intel = createFakeChatLogFile(
      'aldarin.intel_20261223_220000_2.txt',
      `${HEADER.replace('CHANNEL', 'aldarin.intel')}\r\n[ 2026.12.23 21:04:05 ] Dras Okoye > K7-MDS Vex Arden Moru Tal +1 sabre loki\r\n[ 2026.12.23 21:04:30 ] Bel Torin > anyone up for roams later?\r\n`,
      NEWER_MODIFIED,
    )
    const { watcher, reports, previews } = collect(['aldarin.intel'], [intel])

    await watcher.poll()

    expect(reports).toEqual([
      {
        system: K7_MDS,
        status: 'hostile',
        hostileCount: 3,
        pilots: ['Vex Arden', 'Moru Tal'],
        ships: ['sabre', 'loki'],
        pilotShips: [],
        text: 'K7-MDS Vex Arden Moru Tal +1 sabre loki',
        channel: 'aldarin.intel',
        reporter: 'Dras Okoye',
        at: Date.UTC(2026, 11, 23, 21, 4, 5),
      },
    ])
    expect(previews).toHaveLength(2)
    expect(previews[1]).toEqual({
      channel: 'aldarin.intel',
      at: Date.UTC(2026, 11, 23, 21, 4, 30),
      text: 'anyone up for roams later?',
      report: null,
    })
  })
})
