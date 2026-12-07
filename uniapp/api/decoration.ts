import type { components } from '../../web/src/generated/openapi'
import { modulePages } from '../src/generated/module-pages'

type Schemas = components['schemas']
type Link = Schemas['ApplicationDecorationLink']
export type DecorationComponent = Schemas['ApplicationDecorationComponent']

const shopRoutes: Record<string, string> = {
  home: '/pages/index/index',
  news: '/pages/news/news',
  profile: '/pages/user/user',
  settings: '/pages/user_set/user_set',
  favorites: '/pages/collection/collection',
  customer_service: '/pages/customer_service/customer_service',
  wallet: '/packages/pages/user_wallet/user_wallet',
  privacy: '/pages/agreement/agreement?type=privacy',
  service: '/pages/agreement/agreement?type=service',
}

export function decorationPageRoute(link: Link) {
  const name = String(link.target)
  if (link.target_type === 'shop') return shopRoutes[name]
  if (link.target_type === 'article' && /^\d+$/.test(name)) return `/pages/news_detail/news_detail?id=${name}`
  return undefined
}

export function openDecorationLink(link: Link | undefined) {
  if (!link) return
  const route = decorationPageRoute(link)
  const target = String(link.target)
  if (route && modulePages.includes(route.slice(1).split('?')[0])) {
    if (link.target_type === 'shop' && ['home', 'profile', 'news'].includes(target)) {
      uni.reLaunch({ url: route })
    } else {
      uni.navigateTo({ url: route })
    }
  } else if (link.target_type === 'custom' && /^https?:\/\//i.test(target)) {
    // #ifdef WEB
    globalThis.location.assign(target)
    // #endif
    // #ifdef APP
    uni.navigateTo({ url: '/pages/web_link/web_link?target=' + encodeURIComponent(target) })
    // #endif
  } else if (link.target_type === 'mini_program' && typeof link.query?.app_id === 'string') {
    // #ifdef MP-WEIXIN
    uni.navigateToMiniProgram({ appId: link.query.app_id, path: target })
    // #endif
  }
}

export function applyDecorationNavigation(meta: DecorationComponent['content'] | undefined) {
  if (typeof meta?.title === 'string' && meta.title.trim()) uni.setNavigationBarTitle({ title: meta.title })
  const color = meta?.bg_color ?? meta?.navigationBarColor
  if (typeof color === 'string' && /^#[\da-f]{6}$/i.test(color)) {
    uni.setNavigationBarColor({
      frontColor: (meta?.text_color === 2 || meta?.topTextColor === 'black') ? '#000000' : '#ffffff',
      backgroundColor: color,
    })
  }
}
