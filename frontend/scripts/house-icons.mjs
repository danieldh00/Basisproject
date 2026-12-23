// Generates the icons of the house page from public/house-app/icon.svg.
// Run by hand after the icon changes: `node scripts/house-icons.mjs`; the PNGs are committed.
// Needs Chromium: set PW_CHROMIUM_PATH, or let Playwright find its own.
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

import { chromium } from '@playwright/test'

const out = join(dirname(fileURLToPath(import.meta.url)), '..', 'public', 'house-app')
const tile = readFileSync(join(out, 'icon.svg'), 'utf8')
// Phones cut their own corners: iOS paints transparent corners black, Android masks to its own shape.
const square = tile.replace(' rx="14" fill="url(#tile)"', ' fill="url(#tile)"')
if (square === tile) throw new Error('icon.svg: background tile not found')
// Android may cut away everything outside the middle 80 %, so the house is drawn smaller on a full background.
const maskable = square.replace(/(<rect id="ground"[^>]*>)([\s\S]*)<\/svg>/, '$1<g transform="translate(8 8) scale(.75)">$2</g></svg>')

const files = [
  ['icon-48.png', 48, tile],
  ['icon-192.png', 192, tile],
  ['icon-512.png', 512, tile],
  ['apple-touch-icon.png', 180, square],
  ['maskable-512.png', 512, maskable],
]

const browser = await chromium.launch(process.env.PW_CHROMIUM_PATH ? { executablePath: process.env.PW_CHROMIUM_PATH } : {})
const page = await browser.newPage()
for (const [name, size, svg] of files) {
  await page.setViewportSize({ width: size, height: size })
  const source = `data:image/svg+xml;base64,${Buffer.from(svg).toString('base64')}`
  await page.setContent(`<body style="margin:0"><img src="${source}" width="${size}" height="${size}" style="display:block"></body>`)
  await page.screenshot({ path: join(out, name), omitBackground: true })
}
await browser.close()
