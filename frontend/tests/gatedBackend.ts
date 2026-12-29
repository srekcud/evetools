export interface GatedAnswer {
  status?: number
  body?: unknown
}

export type GatedRoutes = (url: string) => GatedAnswer | undefined

interface Waiting {
  url: string
  resolve: (response: Response) => void
}

function responseOf(answer: GatedAnswer): Response {
  return new Response(JSON.stringify(answer.body ?? {}), { status: answer.status ?? 200, headers: { 'Content-Type': 'application/json' } })
}

export function gatedBackend() {
  let routes: GatedRoutes = () => undefined
  let waiting: Waiting[] = []
  vi.stubGlobal('fetch', vi.fn((input: RequestInfo | URL) => {
    const url = String(input)
    const answer = routes(url)
    if (answer !== undefined) return Promise.resolve(responseOf(answer))
    return new Promise<Response>(resolve => waiting.push({ url, resolve }))
  }))
  return {
    hold(): void {
      routes = () => undefined
      waiting = []
    },
    serve(served: GatedRoutes): void {
      routes = served
      waiting = waiting.filter(({ url, resolve }) => {
        const answer = served(url)
        if (answer !== undefined) resolve(responseOf(answer))
        return answer === undefined
      })
    },
  }
}
