import {
  channelNameFromFileName,
  decodeChatLogBytes,
  parseChatLogHeader,
  parseChatLogLine,
} from '@/intel/chatLogLine'
import { utf16leBytes } from './chatLogFixtures'

describe('chat log line', () => {
  it('decodes a UTF-16LE file with a byte order mark and parses its message line in UTC', () => {
    const raw = '[ 2026.12.23 21:04:05 ] Dras Okoye > K7-MDS Vex Arden Moru Tal +1 sabre loki\r\nZoé\r\n'

    const decoded = decodeChatLogBytes(utf16leBytes(raw).buffer as ArrayBuffer)
    const lines = decoded.split('\n')

    expect(decoded).toBe(
      '[ 2026.12.23 21:04:05 ] Dras Okoye > K7-MDS Vex Arden Moru Tal +1 sabre loki\nZoé\n',
    )
    expect(parseChatLogLine(lines[0])).toEqual({
      at: Date.UTC(2026, 11, 23, 21, 4, 5),
      speaker: 'Dras Okoye',
      text: 'K7-MDS Vex Arden Moru Tal +1 sabre loki',
    })
    expect(parseChatLogLine('[ 2026.12.23 21:04:05 ] A>B > hi there')).toEqual({
      at: Date.UTC(2026, 11, 23, 21, 4, 5),
      speaker: 'A>B',
      text: 'hi there',
    })
  })

  it('ignores header, separator and empty lines and reads the channel name from the header', () => {
    const header = [
      '---------------------------------------------------------------',
      '  Channel ID:      player_123',
      '  Channel Name:    aldarin.intel',
      '  Listener:        Dras Okoye',
      '---------------------------------------------------------------',
      '',
    ]

    expect(header.map(parseChatLogLine)).toEqual([null, null, null, null, null, null])
    expect(parseChatLogHeader(header)).toBe('aldarin.intel')
    expect(parseChatLogHeader(['  Listener:        Dras Okoye'])).toBeNull()
  })

  it('deduces the channel name from the file name', () => {
    expect(channelNameFromFileName('aldarin.intel_20261223_210000_123456789.txt')).toBe('aldarin.intel')
    expect(channelNameFromFileName('Local_20261223_210000_123456789.txt')).toBe('Local')
    expect(channelNameFromFileName('notes.txt')).toBeNull()
  })
})
