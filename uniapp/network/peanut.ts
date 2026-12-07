import type { ClientDecoder, ClientSession } from '@peanut-admin/client'
import { createMobileClient } from './client'

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
}

const decodePeanutResponse: ClientDecoder = (response) => {
  if (!isRecord(response) || typeof response.status !== 'number') {
    return { kind: 'business', code: 'INVALID_RESPONSE', message: '响应格式无效' }
  }

  const { status, body } = response
  let payload: unknown = body
  if (typeof body === 'string') {
    try {
      payload = JSON.parse(body)
    } catch {
      // Some HTTP error pages return text. The status still applies.
    }
  }
  const envelope = isRecord(payload) ? payload : null
  const message = typeof envelope?.msg === 'string' ? envelope.msg : undefined
  if (status === 401 || (status >= 200 && status < 300 && envelope?.code === 40100)) {
    return { kind: 'unauthorized', code: 'AUTH_REQUIRED', message: message ?? '请先登录' }
  }

  if (status >= 200 && status < 300 && envelope?.code === 20000 && 'data' in envelope) {
    return { kind: 'success', data: envelope.data }
  }
  if (envelope && typeof envelope.code === 'number' && envelope.code !== 20000) {
    return { kind: 'business', code: String(envelope.code), message: message ?? '请求失败' }
  }
  if (status < 200 || status >= 300) {
    return { kind: 'business', code: `HTTP_${status}`, message: message ?? '请求失败' }
  }
  return { kind: 'business', code: 'INVALID_RESPONSE', message: '响应格式无效' }
}

export function apiOrigin(): string {
  const configured = String(import.meta.env.VITE_APP_BASE_URL ?? '').trim()
  if (configured) return configured
  // #ifdef WEB
  return globalThis.location.origin
  // #endif
  // #ifndef WEB
  throw new Error('请配置本项目的 VITE_APP_BASE_URL')
  // #endif
}

export function createPeanutClient(session: ClientSession, request?: Parameters<typeof createMobileClient>[3]) {
  return createMobileClient(apiOrigin(), decodePeanutResponse, session, request)
}

export function createPublicPeanutClient() {
  return createPeanutClient({
    accessToken: () => null,
    clear: () => {},
  })
}
