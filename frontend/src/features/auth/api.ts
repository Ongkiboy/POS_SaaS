import { api, ensureCsrfCookie } from '@/lib/api'

export interface LoginPayload {
  email: string
  password: string
}

export interface LoginResult {
  user: {
    id: number
    name: string
    email?: string
    role?: string
  }
}

/** Alur Sanctum SPA: ambil cookie CSRF dulu, lalu POST /api/v1/auth/login. */
export async function login(payload: LoginPayload): Promise<LoginResult> {
  await ensureCsrfCookie()
  const response = await api<LoginResult>('/auth/login', { method: 'POST', body: payload })
  return response.data
}
