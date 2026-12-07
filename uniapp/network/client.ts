import { createClient, type ClientDecoder, type ClientSession } from '@peanut-admin/client'
import { createUniAppClientTransport, type UniAppClientRequest } from '@peanut-admin/uniapp'

type MobileRequest = UniAppClientRequest<Record<string, unknown>>

function responseHeaders(values: Record<string, unknown>) {
  const headers = new Map<string, string>()
  for (const [name, value] of Object.entries(values)) {
    if (typeof value === 'string') headers.set(name.toLowerCase(), value)
  }
  return { get: (name: string) => headers.get(name.toLowerCase()) ?? null }
}

const requestJson: MobileRequest = (options) => uni.request({
  url: options.url,
  method: options.method,
  data: options.data,
  header: options.header,
  timeout: 20_000,
  success: (response) => options.success?.({
    data: {
      status: response.statusCode,
      headers: responseHeaders(response.header),
      body: response.data,
    },
  }),
  fail: options.fail,
})

export function uploadFile(filePath: string, name: string): MobileRequest {
  return (options) => uni.uploadFile({
    url: options.url,
    filePath,
    name,
    header: options.header,
    success: (response) => options.success?.({
      data: { status: response.statusCode, body: response.data },
    }),
    fail: options.fail,
  })
}

export function createMobileClient(
  baseUrl: string,
  decoder: ClientDecoder,
  session: ClientSession,
  request = requestJson,
) {
  const transport = createUniAppClientTransport({ baseUrl, request })
  return createClient({ transport, decoder, session })
}
