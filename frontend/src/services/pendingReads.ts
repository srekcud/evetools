const pendingReads = new Map<string, Promise<Response>>()

export function forgetPendingReads(): void {
  pendingReads.clear()
}

export async function sharedRead(input: RequestInfo | URL, init: RequestInit): Promise<Response> {
  const key = JSON.stringify([String(input), [...new Headers(init.headers)]])
  let pending = pendingReads.get(key)
  if (!pending) {
    pending = fetch(input, init)
    pendingReads.set(key, pending)
    const forget = () => {
      if (pendingReads.get(key) === pending) pendingReads.delete(key)
    }
    pending.then(forget, forget)
  }

  return (await pending).clone()
}
