/**
 * What the 3D house keeps on this device to open quickly (ADR 0084): its last picture, the light that was worked out and its painted surfaces.
 * Private, so it goes away when somebody signs out. Everything here may fail: then the house is simply built again.
 */
const NAME = 'house'
/** The parts of a lifelike room (ADR 0092) are kept as they came, and the painted surfaces of the house (ADR 0100). */
type Kept = 'light' | 'picture' | `room-${string}` | `paint-${string}`
const TABLE = 'kept'

function open(): Promise<IDBDatabase | null> {
  return new Promise((resolve) => {
    if (typeof indexedDB === 'undefined') {
      resolve(null)
      return
    }
    try {
      const request = indexedDB.open(NAME, 2)
      request.onupgradeneeded = () => {
        // Everything in it can be fetched or worked out again.
        if (request.result.objectStoreNames.contains(TABLE)) request.result.deleteObjectStore(TABLE)
        request.result.createObjectStore(TABLE)
      }
      request.onsuccess = () => {
        const base = request.result
        base.onversionchange = () => {
          base.close()
        }
        resolve(base)
      }
      request.onerror = () => {
        resolve(null)
      }
    } catch {
      resolve(null)
    }
  })
}

async function run(mode: IDBTransactionMode, work: (table: IDBObjectStore) => IDBRequest): Promise<unknown> {
  const base = await open()
  if (base === null) return undefined
  try {
    return await new Promise<unknown>((resolve) => {
      const request = work(base.transaction(TABLE, mode).objectStore(TABLE))
      request.onsuccess = () => {
        resolve(request.result)
      }
      request.onerror = () => {
        resolve(undefined)
      }
    })
  } catch {
    return undefined
  } finally {
    base.close()
  }
}

/** The bytes kept under a name, only when they belong to this key. */
export async function readKept(name: Kept, key: string): Promise<Uint8Array<ArrayBuffer> | null> {
  const kept = await run('readonly', (table) => table.get(name))
  if (typeof kept !== 'object' || kept === null || !('key' in kept) || kept.key !== key || !('bytes' in kept) || !(kept.bytes instanceof ArrayBuffer)) return null
  return new Uint8Array(kept.bytes)
}

export async function keep(name: Kept, key: string, bytes: ArrayBuffer): Promise<void> {
  await run('readwrite', (table) => table.put({ key, bytes }, name))
}

export function forgetHouse(): void {
  if (typeof indexedDB !== 'undefined') indexedDB.deleteDatabase(NAME)
}

/** A short name for a large piece of text or a file; null where the browser cannot make one. */
export async function fingerprint(content: string | Uint8Array<ArrayBuffer>): Promise<string | null> {
  if (typeof crypto === 'undefined' || !('subtle' in crypto)) return null
  const hash = await crypto.subtle.digest('SHA-256', typeof content === 'string' ? new TextEncoder().encode(content) : content)
  return Array.from(new Uint8Array(hash), (b) => b.toString(16).padStart(2, '0')).join('')
}
