import type { Page } from '@playwright/test'

/**
 * DOM/CSS layout checks (no screenshots). Returns a list of human-readable problems:
 * - horizontal overflow of the page,
 * - visible elements that stick out of the viewport horizontally,
 * - text clipped inside its own box (overflow hidden with scrollWidth > clientWidth),
 * - overlapping siblings (two visible, non-positioned children of one parent that intersect),
 * - interactive elements smaller than 24×24 px (WCAG 2.2 target size, minimum; links in running text exempt).
 *
 * Elements can opt out with `data-layout-ignore` (e.g. intentional overlays).
 */
export async function findLayoutProblems(page: Page): Promise<string[]> {
  return page.evaluate(() => {
    const problems: string[] = []
    const tolerance = 1
    const doc = document.documentElement
    const viewportWidth = doc.clientWidth

    const describe = (el: Element): string => {
      const id = el.id ? `#${el.id}` : ''
      const cls = typeof el.className === 'string' && el.className ? `.${el.className.trim().split(/\s+/).join('.')}` : ''
      const text = el.textContent.trim().slice(0, 30)
      return `<${el.tagName.toLowerCase()}${id}${cls}> "${text}"`
    }
    const isVisible = (el: Element): boolean => {
      const style = getComputedStyle(el)
      const rect = el.getBoundingClientRect()
      return style.display !== 'none' && style.visibility !== 'hidden' && rect.width > 0 && rect.height > 0
    }
    const ignored = (el: Element): boolean => el.closest('[data-layout-ignore]') !== null

    if (doc.scrollWidth > viewportWidth + tolerance) {
      problems.push(`page overflows horizontally: ${String(doc.scrollWidth)}px > ${String(viewportWidth)}px`)
    }

    const elements = Array.from(document.body.querySelectorAll('*')).filter((el) => isVisible(el) && !ignored(el))

    for (const el of elements) {
      const rect = el.getBoundingClientRect()
      const style = getComputedStyle(el)
      if (rect.left < -tolerance || rect.right > viewportWidth + tolerance) {
        problems.push(`outside viewport: ${describe(el)} (${String(Math.round(rect.left))}..${String(Math.round(rect.right))})`)
      }
      const clips = ['hidden', 'clip'].includes(style.overflowX)
      if (clips && el.scrollWidth > el.clientWidth + tolerance && style.textOverflow !== 'ellipsis') {
        problems.push(`clipped content: ${describe(el)}`)
      }
      // WCAG 2.5.8 exempts links inside running text (inline exception).
      const inlineTextLink = el.matches('a[href]') && style.display === 'inline' && el.closest('p, li, td, dd') !== null
      if (!inlineTextLink && el.matches('a[href], button, input, select, textarea') && (rect.width < 24 || rect.height < 24)) {
        problems.push(`target smaller than 24px: ${describe(el)} (${String(Math.round(rect.width))}×${String(Math.round(rect.height))})`)
      }
    }

    const inFlow = (el: Element): boolean => ['static', 'relative', 'sticky'].includes(getComputedStyle(el).position)
    for (const parent of elements.concat(document.body)) {
      const children = Array.from(parent.children).filter((c) => isVisible(c) && !ignored(c) && inFlow(c))
      for (let i = 0; i < children.length; i++) {
        for (let j = i + 1; j < children.length; j++) {
          const a = children[i]?.getBoundingClientRect()
          const b = children[j]?.getBoundingClientRect()
          if (!a || !b) continue
          const overlapX = Math.min(a.right, b.right) - Math.max(a.left, b.left)
          const overlapY = Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top)
          if (overlapX > tolerance && overlapY > tolerance) {
            problems.push(`overlap: ${describe(children[i] as Element)} and ${describe(children[j] as Element)}`)
          }
        }
      }
    }
    return problems
  })
}
