import { computed, ref } from 'vue'
import { apiOrigin, createPeanutClient } from './peanut'

const token = ref<string | null>(null)
let generation = 0

function sessionStorageKey() {
  return `peanut:mobile:member:${apiOrigin()}`
}

export function restoreSession() {
  try {
    const saved: unknown = uni.getStorageSync(sessionStorageKey())
    if (typeof saved === 'string' && saved.length > 0) token.value = saved
  } catch {
    // A runtime with storage disabled starts signed out.
  }
}

function replaceToken(next: string | null) {
  generation += 1
  token.value = next
  try {
    if (next === null) uni.removeStorageSync(sessionStorageKey())
    else uni.setStorageSync(sessionStorageKey(), next)
  } catch {
    // The active session remains available when persistence is unavailable.
  }
}

export const hasSession = computed(() => token.value !== null)

export function beginSession(token: string) {
  replaceToken(token)
}

export function captureSession(request?: Parameters<typeof createPeanutClient>[1]) {
  const current = generation
  const client = createPeanutClient({
    accessToken: () => current === generation ? token.value : null,
    clear: (expected) => {
      if (current === generation && token.value === expected) replaceToken(null)
    },
  }, request)
  return {
    client,
    isCurrent: () => current === generation,
    end: () => {
      if (current === generation) replaceToken(null)
    },
  }
}
