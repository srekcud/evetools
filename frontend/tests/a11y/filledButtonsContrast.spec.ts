import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join, relative, resolve } from 'node:path'

const SOURCE_ROOT = resolve(__dirname, '../../src')
const QUOTED_STRING = /"([^"]*)"|'([^']*)'|`([^`]*)`/g
const SOURCE_EXTENSIONS = ['.vue', '.ts']

function sourceFiles(directory: string): string[] {
  return readdirSync(directory).flatMap((entry) => {
    const path = join(directory, entry)
    if (statSync(path).isDirectory()) return sourceFiles(path)
    return SOURCE_EXTENSIONS.some((extension) => path.endsWith(extension)) ? [path] : []
  })
}

function classLists(): { file: string; tokens: Set<string> }[] {
  return sourceFiles(SOURCE_ROOT).flatMap((path) => {
    const content = readFileSync(path, 'utf8')
    return Array.from(content.matchAll(QUOTED_STRING), (match) => ({
      file: relative(SOURCE_ROOT, path),
      tokens: new Set((match[1] ?? match[2] ?? match[3] ?? '').split(/\s+/)),
    }))
  })
}

function filesWhere(predicate: (tokens: Set<string>) => boolean): string[] {
  return Array.from(new Set(classLists().filter(({ tokens }) => predicate(tokens)).map(({ file }) => file))).sort()
}

describe('filled buttons keep AA contrast on their label', () => {
  it('has no white label on a cyan fill that lightens on hover', () => {
    expect(filesWhere((tokens) => tokens.has('hover:bg-cyan-500') && tokens.has('text-white'))).toEqual([])
  })

  it('has no amber-600 fill, which fails AA with white text: use btn-warning', () => {
    expect(filesWhere((tokens) => tokens.has('bg-amber-600'))).toEqual([])
  })

  it('has no emerald-600 fill, which fails AA with white text: use btn-success', () => {
    expect(filesWhere((tokens) => tokens.has('bg-emerald-600'))).toEqual([])
  })

  it('still scans the source tree', () => {
    expect(classLists().length).toBeGreaterThan(1000)
    expect(filesWhere((tokens) => tokens.has('btn-primary')).length).toBeGreaterThan(40)
  })
})
