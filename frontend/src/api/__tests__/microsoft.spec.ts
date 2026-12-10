import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'

import { ApiContractError } from '../errors'
import { connectMicrosoft, disconnectMicrosoft, fetchMicrosoft, microsoftErrorLabel, retryMicrosoftMailbox, verifyMicrosoft } from '../microsoft'

const idle = {
  connection: null,
  flow: { step: null, user_code: null, verification_uri: null, expires_at: null, error: null, detail: null },
  inbound: { accepted: 0, ignored: 0 },
}

describe('microsoft api', () => {
  it('walks through the koppeling', async () => {
    const waiting = { ...idle, flow: { ...idle.flow, step: 'graph_login', user_code: 'ABCD-1234', verification_uri: 'https://microsoft.com/devicelogin', expires_at: '2026-12-10T19:20:00Z' } }
    const client = fakeApi({
      'GET /api/microsoft': [200, { data: idle }],
      'POST /api/microsoft/connect': [202, { data: waiting }],
      'POST /api/microsoft/mailbox': [202, { data: waiting }],
      'POST /api/microsoft/verify': [202, { data: idle }],
      'DELETE /api/microsoft': [200, { data: idle }],
    })

    await expect(fetchMicrosoft(client)).resolves.toEqual(idle)
    await expect(connectMicrosoft('dashboard@example.com', client)).resolves.toMatchObject({ flow: { user_code: 'ABCD-1234' } })
    await expect(retryMicrosoftMailbox(client)).resolves.toMatchObject({ flow: { step: 'graph_login' } })
    await expect(verifyMicrosoft(client)).resolves.toEqual(idle)
    await expect(disconnectMicrosoft(client)).resolves.toEqual(idle)
  })

  it('never shows a sign-in page that is not https', async () => {
    const client = fakeApi({
      'GET /api/microsoft': [200, { data: { ...idle, flow: { ...idle.flow, step: 'graph_login', user_code: 'X', verification_uri: 'http://evil.example/login' } } }],
    })

    await expect(fetchMicrosoft(client)).rejects.toBeInstanceOf(ApiContractError)
  })

  it('labels errors, also unknown ones', () => {
    expect(microsoftErrorLabel(null)).toBeNull()
    expect(microsoftErrorLabel('scope_too_wide')).toContain('andere postvakken')
    expect(microsoftErrorLabel('iets_nieuws')).toBe('Fout bij Microsoft (iets_nieuws).')
  })
})
