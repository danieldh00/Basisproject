import type { Page } from '@playwright/test'

/**
 * DOM/CSS layout checks (no screenshots). Returns a list of human-readable problems:
 * - horizontal overflow of the page,
 * - visible elements that stick out of the viewport horizontally (elements inside a horizontal scroll or
 *   clip container are measured against that container instead: a board with columns that scroll
 *   sideways on 375 px is fine as long as the container itself fits),
 * - text clipped inside its own box (overflow hidden with scrollWidth > clientWidth),
 * - overlapping siblings (two visible, non-positioned children of one parent that intersect; inline
 *   elements are compared per line box via getClientRects, so wrapped text does not count),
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
    /** Nearest ancestor (below body) that scrolls or clips horizontally; its own box is checked instead. */
    const horizontalContainer = (el: Element): Element | null => {
      for (let node = el.parentElement; node && node !== document.body; node = node.parentElement) {
        if (['auto', 'scroll', 'hidden', 'clip'].includes(getComputedStyle(node).overflowX)) return node
      }
      return null
    }
    const intersects = (a: DOMRect, b: DOMRect): boolean =>
      Math.min(a.right, b.right) - Math.max(a.left, b.left) > tolerance && Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top) > tolerance
    /** Line boxes for inline elements (a wrapped span has one rect per line), else the border box. */
    const boxes = (el: Element): DOMRect[] => {
      const rects = getComputedStyle(el).display === 'inline' ? Array.from(el.getClientRects()) : []
      return rects.length > 0 ? rects : [el.getBoundingClientRect()]
    }

    if (doc.scrollWidth > viewportWidth + tolerance) {
      problems.push(`page overflows horizontally: ${String(doc.scrollWidth)}px > ${String(viewportWidth)}px`)
    }

    const elements = Array.from(document.body.querySelectorAll('*')).filter((el) => isVisible(el) && !ignored(el))

    for (const el of elements) {
      const rect = el.getBoundingClientRect()
      const style = getComputedStyle(el)
      if ((rect.left < -tolerance || rect.right > viewportWidth + tolerance) && horizontalContainer(el) === null) {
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
          const a = children[i]
          const b = children[j]
          if (!a || !b) continue
          const boxesB = boxes(b)
          if (boxes(a).some((ra) => boxesB.some((rb) => intersects(ra, rb)))) {
            problems.push(`overlap: ${describe(children[i] as Element)} and ${describe(children[j] as Element)}`)
          }
        }
      }
    }
    return problems
  })
}
