import { beforeEach, describe, expect, it, vi } from 'vitest'
import { api, ensureCsrfCookie } from '@/lib/api'
import { login } from '../api'

vi.mock('@/lib/api', () => ({ api: vi.fn<() => void>(), ensureCsrfCookie: vi.fn<() => void>() }))

describe('auth api', () => {
  beforeEach(() => {
    vi.mocked(api).mockReset()
    vi.mocked(ensureCsrfCookie).mockReset()
  })

  it('mengambil cookie CSRF dulu, lalu POST /auth/login dan mengembalikan data', async () => {
    const order: string[] = []
    vi.mocked(ensureCsrfCookie).mockImplementation(async () => {
      order.push('csrf')
    })
    vi.mocked(api).mockImplementation(async () => {
      order.push('login')
      return {
        success: true,
        data: { user: { id: 1, name: 'Iki' } },
        message: 'Login berhasil',
      } as never
    })

    const result = await login({ email: 'owner@kopipagi.test', password: 'Rahasia123' })

    expect(order).toEqual(['csrf', 'login'])
    expect(api).toHaveBeenCalledWith('/auth/login', {
      method: 'POST',
      body: { email: 'owner@kopipagi.test', password: 'Rahasia123' },
    })
    expect(result).toEqual({ user: { id: 1, name: 'Iki' } })
  })
})
