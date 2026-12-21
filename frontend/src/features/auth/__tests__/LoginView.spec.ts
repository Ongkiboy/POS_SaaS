import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { ApiError } from '@/lib/api'
import { useAuthStore } from '@/stores/auth'
import { login, type LoginResult } from '../api'
import LoginView from '../views/LoginView.vue'

vi.mock('../api', () => ({ login: vi.fn<() => void>() }))

const loginMock = vi.mocked(login)
const ok: LoginResult = { user: { id: 1, name: 'Iki', role: 'OWNER' } }
const EMAIL = 'owner@kopipagi.test'

async function mountAt(path: string) {
  const pinia = createPinia()
  setActivePinia(pinia)
  const empty = { render: () => null }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: empty },
      { path: '/app', name: 'app', component: empty },
      { path: '/login', name: 'login', component: LoginView },
    ],
  })
  await router.push(path)
  await router.isReady()
  const wrapper = mount(LoginView, { global: { plugins: [pinia, router] } })
  return { wrapper, router, auth: useAuthStore() }
}

async function fill(wrapper: VueWrapper): Promise<void> {
  await wrapper.get('#email').setValue(EMAIL)
  await wrapper.get('#password').setValue('Rahasia123')
}

async function submitForm(wrapper: VueWrapper): Promise<void> {
  await fill(wrapper)
  await wrapper.get('form').trigger('submit')
  await flushPromises()
}

describe('LoginView', () => {
  beforeEach(() => {
    loginMock.mockReset()
  })

  it('login sukses menyimpan user dan pindah ke halaman awal', async () => {
    loginMock.mockResolvedValueOnce(ok)
    const { wrapper, router, auth } = await mountAt('/login')

    await submitForm(wrapper)

    expect(loginMock).toHaveBeenCalledWith({ email: EMAIL, password: 'Rahasia123' })
    expect(auth.isAuthenticated).toBe(true)
    expect(router.currentRoute.value.name).toBe('home')
  })

  it('mengikuti ?redirect= bila path internal', async () => {
    loginMock.mockResolvedValueOnce(ok)
    const { wrapper, router } = await mountAt('/login?redirect=/app')

    await submitForm(wrapper)

    expect(router.currentRoute.value.name).toBe('app')
  })

  it.each(['//evil.test', 'https://evil.test'])('menolak redirect eksternal %s', async (target) => {
    loginMock.mockResolvedValueOnce(ok)
    const { wrapper, router } = await mountAt(`/login?redirect=${encodeURIComponent(target)}`)

    await submitForm(wrapper)

    expect(router.currentRoute.value.name).toBe('home')
  })

  it.each([
    [422, 'INVALID_CREDENTIALS', 'Email atau password salah.'],
    [423, 'ACCOUNT_LOCKED', 'Akun terkunci sementara. Coba lagi dalam 15 menit.'],
    [403, 'ACCOUNT_INACTIVE', 'Akun nonaktif. Hubungi pemilik.'],
    [429, 'RATE_LIMITED', 'Terlalu banyak permintaan. Coba lagi nanti.'],
  ])('menampilkan pesan SRS untuk %i %s', async (status, code, message) => {
    loginMock.mockRejectedValueOnce(new ApiError(status, code, 'teks dari server'))
    const { wrapper, router, auth } = await mountAt('/login')

    await submitForm(wrapper)

    const alert = wrapper.get('[data-testid="form-error"]')
    expect(alert.text()).toBe(message)
    expect(alert.text()).not.toContain(EMAIL)
    expect((wrapper.get('#password').element as HTMLInputElement).value).toBe('')
    expect(auth.isAuthenticated).toBe(false)
    expect(router.currentRoute.value.name).toBe('login')
  })

  it('kode error tak dikenal memakai pesan dari server', async () => {
    loginMock.mockRejectedValueOnce(
      new ApiError(500, 'INTERNAL_ERROR', 'Terjadi kesalahan pada server.'),
    )
    const { wrapper } = await mountAt('/login')

    await submitForm(wrapper)

    expect(wrapper.get('[data-testid="form-error"]').text()).toBe('Terjadi kesalahan pada server.')
  })

  it('422 VALIDATION_ERROR ditampilkan per field, bukan sebagai pesan umum', async () => {
    loginMock.mockRejectedValueOnce(
      new ApiError(422, 'VALIDATION_ERROR', 'Input tidak valid', {
        email: ['Email wajib diisi.'],
        password: ['Password wajib diisi.'],
      }),
    )
    const { wrapper } = await mountAt('/login')

    await submitForm(wrapper)

    expect(wrapper.get('[data-testid="error-email"]').text()).toBe('Email wajib diisi.')
    expect(wrapper.get('[data-testid="error-password"]').text()).toBe('Password wajib diisi.')
    expect(wrapper.find('[data-testid="form-error"]').exists()).toBe(false)
  })

  it('menampilkan state loading dan mencegah kirim ganda', async () => {
    let resolve!: (value: LoginResult) => void
    loginMock.mockReturnValueOnce(
      new Promise<LoginResult>((r) => {
        resolve = r
      }),
    )
    const { wrapper } = await mountAt('/login')

    await fill(wrapper)
    await wrapper.get('form').trigger('submit')
    const button = wrapper.get('button[type="submit"]')

    expect(button.attributes('disabled')).toBeDefined()
    expect(button.text()).toBe('Memproses...')

    await wrapper.get('form').trigger('submit')
    expect(loginMock).toHaveBeenCalledTimes(1)

    resolve(ok)
    await flushPromises()
    expect(button.attributes('disabled')).toBeUndefined()
  })
})
