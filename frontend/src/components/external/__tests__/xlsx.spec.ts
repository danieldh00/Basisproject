import { describe, expect, it } from 'vitest'

import { MAX_CELL_CHARS, buildXlsx, cellText, columnName, crc32, sheetName, zip } from '../xlsx'

const text = (bytes: Uint8Array): string => new TextDecoder().decode(bytes)

describe('xlsx writer', () => {
  it('computes the standard crc32', () => {
    expect(crc32(new TextEncoder().encode('123456789'))).toBe(0xcbf43926)
  })

  it('names columns and cleans sheet names', () => {
    expect(columnName(0)).toBe('A')
    expect(columnName(25)).toBe('Z')
    expect(columnName(27)).toBe('AB')
    expect(sheetName('a/b:c*d?e[f]g\\h')).toBe('a b c d e f g h')
    expect(sheetName('x'.repeat(40))).toHaveLength(31)
    expect(sheetName('')).toBe('Blad1')
  })

  it('writes a stored zip with local headers, a central directory and an end record', () => {
    const bytes = zip([['a.txt', new TextEncoder().encode('hallo')]])
    const view = new DataView(bytes.buffer)
    expect(view.getUint32(0, true)).toBe(0x04034b50)
    expect(view.getUint32(bytes.length - 22, true)).toBe(0x06054b50)
    expect(view.getUint16(bytes.length - 22 + 10, true)).toBe(1)
    expect(text(bytes)).toContain('hallo')
  })

  it('writes the workbook parts, escapes text, keeps numbers numeric and never writes formulas', () => {
    const output = text(buildXlsx('Boeken', ['Titel', 'Pagina\'s'], [['A & <B>', 412], ['=1+1', null]]))
    for (const part of ['[Content_Types].xml', 'xl/workbook.xml', 'xl/worksheets/sheet1.xml', 'xl/styles.xml', '_rels/.rels']) {
      expect(output).toContain(part)
    }
    expect(output).toContain('A &amp; &lt;B&gt;')
    expect(output).toContain('<c r="B2" s="0"><v>412</v></c>')
    expect(output).toContain('t="inlineStr"><is><t xml:space="preserve">=1+1</t>')
    expect(output).not.toContain('<f>')
    expect(output).toContain('<c r="A1" s="1" t="inlineStr">')
  })

  it('cuts text to the Excel cell limit', () => {
    expect(cellText('kort')).toBe('kort')
    const long = cellText('x'.repeat(MAX_CELL_CHARS + 10))
    expect(long).toHaveLength(MAX_CELL_CHARS)
    expect(long.endsWith('…')).toBe(true)
    expect(cellText('x'.repeat(MAX_CELL_CHARS))).toHaveLength(MAX_CELL_CHARS)
  })
})
