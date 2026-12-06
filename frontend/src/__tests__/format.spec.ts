import { describe, expect, it } from 'vitest'

import { formatDateTime } from '../format'

describe('formatDateTime', () => {
  it('shows UTC times in Europe/Amsterdam', () => {
    // 11:40 UTC is 12:40 in winter (CET) and 13:40 in summer (CEST).
    expect(formatDateTime('2026-12-06T11:40:00Z')).toMatch(/6 dec\.? 2026.*12:40/)
    expect(formatDateTime('2026-07-01T11:40:00Z')).toMatch(/13:40/)
  })
})
