import type { LightJob } from '@/api/houseLight'

/** What the page says about the light that the server computes (ADR 0104). */
export interface LightNote {
  tone: 'busy' | 'ready' | 'trouble'
  /** The line that is always in sight. */
  title: string
  /** Whole percentage, or null when there is nothing to measure. */
  percent: number | null
  /** What unfolds below it. */
  lines: string[]
}

const clock = new Intl.DateTimeFormat('nl-NL', { timeZone: 'Europe/Amsterdam', hour: '2-digit', minute: '2-digit' })

/** "eerste-verdieping" becomes "Eerste verdieping". */
const roomName = (address: string): string => address.charAt(0).toUpperCase() + address.slice(1).replace(/-/g, ' ')

/** No more exact than it can be known: other work on the server goes first. */
function timeLeft(seconds: number): string {
  const minutes = seconds / 60
  if (minutes < 4) return 'Nog een paar minuten'
  if (minutes < 58) return `Nog ongeveer ${String(Math.max(5, Math.round(minutes / 5) * 5))} minuten`
  const halves = Math.round(minutes / 30)
  return `Nog ongeveer ${halves % 2 === 0 ? String(halves / 2) : `${String((halves - 1) / 2)},5`} uur`
}

/**
 * One note at a time: what is going on now, else what went wrong. `ready` holds the rooms whose light was finished while this
 * page was open, so the picture is still the one before.
 */
export function lightNote(jobs: LightJob[], ready: ReadonlySet<string>): LightNote | null {
  const job = jobs.find((j) => j.state === 'running') ?? jobs.find((j) => j.state === 'queued')
  if (job !== undefined) {
    const percent = Math.floor(job.progress * 100)
    const others = jobs.filter((j) => j !== job && (j.state === 'queued' || j.state === 'running')).map((j) => roomName(j.room))
    const waiting = others.length === 0 ? [] : [`Daarna: ${others.join(', ')}`]
    const until = 'Tot die tijd is het licht in deze kamer een benadering.'
    if (job.stalled) return { tone: 'trouble', title: 'Licht uitrekenen ligt stil', percent, lines: [roomName(job.room), 'De server heeft al een tijdje niets laten horen.', until] }
    if (job.state === 'queued') return { tone: 'busy', title: 'Licht wordt zo uitgerekend', percent: null, lines: [roomName(job.room), until] }
    return {
      tone: 'busy',
      title: `Licht uitrekenen · ${String(percent)}%`,
      percent,
      lines: [
        roomName(job.room),
        job.seconds_left === null ? 'Bezig' : timeLeft(job.seconds_left),
        ...(job.started_at === null ? [] : [`Begonnen om ${clock.format(new Date(job.started_at))}`]),
        ...waiting,
        until,
      ],
    }
  }
  if (ready.size > 0) return { tone: 'ready', title: 'Nieuw licht staat klaar', percent: null, lines: [[...ready].map(roomName).join(', ')] }
  const failed = jobs.find((j) => j.state === 'failed')
  return failed === undefined ? null : { tone: 'trouble', title: 'Licht uitrekenen is mislukt', percent: null, lines: [roomName(failed.room), 'Het licht in deze kamer blijft een benadering tot het opnieuw is uitgerekend.'] }
}
