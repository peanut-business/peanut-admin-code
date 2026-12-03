import type { components } from '../../web/src/generated/openapi'
import { createPublicPeanutClient } from '../network/peanut'

type Schemas = components['schemas']

export async function getSiteConfig() {
  const config = await createPublicPeanutClient().request<Schemas['ApplicationPublicConfig']>({
    path: '/api/v1/index/config',
    auth: false,
  })
  if (typeof config?.website?.name !== 'string') throw new Error('站点配置缺少网站名称')
  return config
}

export function getSitePolicy(type: 'privacy' | 'service') {
  return createPublicPeanutClient().request<Schemas['ApplicationPolicy']>({
    path: '/api/v1/index/policy',
    data: { type },
    auth: false,
  })
}

export async function getCustomerService() {
  const page = await createPublicPeanutClient().request<Schemas['ApplicationDecorationPage']>({
    path: '/api/v1/decoration/mobile-page',
    data: { type: 3 },
    auth: false,
  })
  if (!Array.isArray(page?.data)) return null
  const content = page.data.find((item) => item.name === 'customer-service')?.content
  if (!content || Array.isArray(content)) return null
  const text = (key: string): string => typeof content[key] === 'string' ? content[key] : ''
  return {
    name: text('title'),
    remark: text('remark'),
    phone: text('mobile'),
    hours: text('time'),
    qrcode: text('qrcode'),
  }
}
