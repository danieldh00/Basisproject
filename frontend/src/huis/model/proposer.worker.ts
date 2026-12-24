import { proposals } from './furnish'
import type { Question } from './propose'

/** Works out other arrangements away from the page, which keeps responding meanwhile; see `propose()`. */
addEventListener('message', ({ data }: MessageEvent<Question>) => {
  postMessage(proposals(data.all, data.plan))
})
