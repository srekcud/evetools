import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

const workflow = readFileSync(resolve(__dirname, '../../../.github/workflows/ci.yml'), 'utf8')

function jobBlock(jobId: string): string {
  const lines = workflow.split('\n')
  const start = lines.findIndex((line) => line === `  ${jobId}:`)
  if (start === -1) throw new Error(`No ${jobId} job in ci.yml`)
  const rest = lines.slice(start + 1)
  const end = rest.findIndex((line) => /^ {2}\S/.test(line))
  return rest.slice(0, end === -1 ? rest.length : end).join('\n')
}

describe('frontend-test job in ci.yml', () => {
  it('runs the vitest suite through the package script', () => {
    expect(jobBlock('frontend-test')).toMatch(/run:\s*npm --prefix frontend test\s*$/m)
  })

  it('uses the same checkout and Node setup as the frontend-lint job', () => {
    const test = jobBlock('frontend-test')
    const lint = jobBlock('frontend-lint')

    for (const shared of [
      /uses: actions\/checkout@\S+/,
      /persist-credentials: false/,
      /uses: actions\/setup-node@\S+/,
      /node-version: '22'/,
      /cache: npm/,
      /cache-dependency-path: frontend\/package-lock\.json/,
      /run: npm --prefix frontend ci/,
    ]) {
      expect(test).toMatch(shared)
      expect(lint).toMatch(shared)
    }
  })

  it('has a timeout and installs no browser', () => {
    const test = jobBlock('frontend-test')

    expect(test).toMatch(/timeout-minutes:\s*\d+/)
    expect(test).not.toMatch(/playwright/i)
  })

  it('keeps the lint and type-check steps in frontend-lint', () => {
    const lint = jobBlock('frontend-lint')

    expect(lint).toContain('npm --prefix frontend run lint')
    expect(lint).toContain('npx vue-tsc -b')
  })
})
