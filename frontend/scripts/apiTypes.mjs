import { readFileSync, writeFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import process from 'node:process'
import { fileURLToPath } from 'node:url'
import openapiTS, { astToString } from 'openapi-typescript'

const frontendDir = resolve(dirname(fileURLToPath(import.meta.url)), '..')

export const OPENAPI_SNAPSHOT_PATH = resolve(frontendDir, 'openapi/openapi.json')
export const GENERATED_TYPES_PATH = resolve(frontendDir, 'src/types/api.generated.ts')

export async function generateApiTypes() {
  const document = JSON.parse(readFileSync(OPENAPI_SNAPSHOT_PATH, 'utf8'))
  const ast = await openapiTS(document, { alphabetize: true, exportType: true, silent: true })
  return astToString(ast)
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  writeFileSync(GENERATED_TYPES_PATH, await generateApiTypes())
}
