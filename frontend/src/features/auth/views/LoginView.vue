<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ApiError } from '@/lib/api'
import { useFormErrors } from '@/lib/useFormErrors'
import { useAuthStore } from '@/stores/auth'
import { login } from '../api'

// Pesan baku FR-AUTH-002 / SDD §4.3. Dipilih lewat error.code karena ada dua jenis 422.
const MESSAGES: Record<string, string> = {
  INVALID_CREDENTIALS: 'Email atau password salah.',
  ACCOUNT_LOCKED: 'Akun terkunci sementara. Coba lagi dalam 15 menit.',
  ACCOUNT_INACTIVE: 'Akun nonaktif. Hubungi pemilik.',
  RATE_LIMITED: 'Terlalu banyak permintaan. Coba lagi nanti.',
}

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { setFromError, first, clear } = useFormErrors()

const email = ref('')
const password = ref('')
const submitting = ref(false)
const formError = ref<string | null>(null)

function errorMessage(error: unknown): string {
  if (error instanceof ApiError) return MESSAGES[error.code] ?? error.message
  return 'Terjadi kesalahan. Silakan coba lagi.'
}

/** Hanya path internal yang boleh jadi tujuan redirect (hindari open redirect). */
function destination() {
  const redirect = route.query.redirect
  if (
    typeof redirect === 'string' &&
    redirect.startsWith('/') &&
    !redirect.startsWith('//') &&
    !redirect.includes('\\')
  ) {
    return redirect
  }
  return { name: 'home' }
}

async function submit(): Promise<void> {
  if (submitting.value) return
  submitting.value = true
  formError.value = null
  clear()

  try {
    const result = await login({ email: email.value, password: password.value })
    auth.setUser({
      id: result.user.id,
      name: result.user.name,
      email: result.user.email ?? email.value,
    })
    await router.replace(destination())
  } catch (error) {
    password.value = ''
    if (setFromError(error)) return
    formError.value = errorMessage(error)
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <main class="mx-auto flex min-h-screen max-w-sm flex-col justify-center p-6">
    <h1 class="text-2xl font-semibold">Masuk</h1>

    <form class="mt-6 space-y-4" novalidate @submit.prevent="submit">
      <div
        v-if="formError"
        role="alert"
        data-testid="form-error"
        class="rounded border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-700"
      >
        {{ formError }}
      </div>

      <div>
        <label for="email" class="block text-sm font-medium">Email</label>
        <input
          id="email"
          v-model="email"
          type="email"
          name="email"
          autocomplete="username"
          :disabled="submitting"
          :aria-invalid="first('email') ? 'true' : 'false'"
          class="mt-1 w-full rounded border border-slate-300 px-3 py-2 disabled:opacity-60"
        />
        <p v-if="first('email')" data-testid="error-email" class="mt-1 text-sm text-red-600">
          {{ first('email') }}
        </p>
      </div>

      <div>
        <label for="password" class="block text-sm font-medium">Password</label>
        <input
          id="password"
          v-model="password"
          type="password"
          name="password"
          autocomplete="current-password"
          :disabled="submitting"
          :aria-invalid="first('password') ? 'true' : 'false'"
          class="mt-1 w-full rounded border border-slate-300 px-3 py-2 disabled:opacity-60"
        />
        <p v-if="first('password')" data-testid="error-password" class="mt-1 text-sm text-red-600">
          {{ first('password') }}
        </p>
      </div>

      <button
        type="submit"
        :disabled="submitting"
        class="w-full rounded bg-slate-900 px-3 py-2 text-white disabled:opacity-60"
      >
        {{ submitting ? 'Memproses...' : 'Masuk' }}
      </button>
    </form>
  </main>
</template>
