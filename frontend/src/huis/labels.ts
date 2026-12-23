import type { Box } from './model/placing'
import type { Label } from './scene/view'

/** Moves the names to their place in the picture. `taken`: where the panels and bars are, so no name hangs half behind them. */
export function placeLabels(root: HTMLElement, next: Label[], taken: Box[]): void {
  const spots = new Map(next.map((q) => [q.id, q]))
  // All sizes are read before anything is moved, so the browser lays the page out once per frame.
  const sizes = new Map([...root.children].filter((el) => el instanceof HTMLElement).map((el) => [el, [el.offsetWidth, el.offsetHeight] as const]))
  const [across, down] = [root.clientWidth, root.clientHeight]
  for (const [el, [width, height]] of sizes) {
    const id = el.dataset.mark ?? ''
    const label = spots.get(id)
    const w = width + 8
    const h = height
    // A device keeps its own picture free: its text hangs above it.
    const up = id.startsWith('room:') ? 0 : 26
    const box = label === undefined ? null : { l: label.x - w / 2, t: label.y - up - h / 2, w, h }
    // Half outside the picture is not readable.
    const inside = box !== null && box.l >= 0 && box.t >= 4 && box.l + w <= across && box.t + h <= down
    const free = inside && label?.visible === true && !taken.some((q) => box.l < q.l + q.w && box.l + w > q.l && box.t < q.t + q.h && box.t + h > q.t)
    if (free) taken.push(box)
    if (label !== undefined) el.style.transform = `translate(${label.x.toFixed(1)}px, ${(label.y - up).toFixed(1)}px) translate(-50%, -50%)`
    el.classList.toggle('shown', free)
  }
}
