import { proposals, type Proposal } from './furnish'
import type { Standing } from './furniture'
import type { RoomPlan } from './lifelike'

export interface Question { all: Standing[]; plan: RoomPlan | undefined }

/** Other arrangements of a room, worked out in a worker. Where there is none, or it fails, the page does it itself. */
export function propose(question: Question): Promise<Proposal[]> {
  const here = (): Proposal[] => proposals(question.all, question.plan)
  if (typeof Worker === 'undefined') return Promise.resolve().then(here)
  return new Promise((resolve, reject) => {
    let worker: Worker
    try {
      worker = new Worker(new URL('./proposer.worker.ts', import.meta.url), { type: 'module' })
    } catch {
      resolve(here())
      return
    }
    worker.onmessage = ({ data }: MessageEvent<Proposal[]>) => {
      worker.terminate()
      resolve(data)
    }
    worker.onerror = worker.onmessageerror = () => {
      worker.terminate()
      try {
        resolve(here())
      } catch (e) {
        reject(e instanceof Error ? e : new Error('Voorstellen maken mislukt.'))
      }
    }
    worker.postMessage(question)
  })
}
