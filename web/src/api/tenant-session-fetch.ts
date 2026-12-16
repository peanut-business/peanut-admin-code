import { ElMessage } from 'element-plus';
import { assertSessionGeneration, getSessionSnapshot } from '@/utils/auth';
import { formatRequestError, createSessionFetch } from '@peanut-admin/client';
import { tenantSessionRecovery } from '@/api/tenant-session-refresh';
import { hasDirectTenantApiAccess } from '@/hooks/permission';
import { useUserStore } from '@/store';

function isVersionedTenantPath(path: string): boolean {
  return (
    path.startsWith('/adminapi/v1/') || path.startsWith('/adminapi/api/v1/')
  );
}

function isTenantApiRequest(request: Request): boolean {
  const api = new URL(
    import.meta.env.VITE_API_BASE_URL || '/',
    window.location.href
  );
  const url = new URL(request.url);
  if (url.origin !== api.origin) return false;
  if (isVersionedTenantPath(url.pathname)) return true;
  if (!url.pathname.startsWith('/adminapi/')) return false;
  const { generation, token } = getSessionSnapshot();
  return (
    token !== null && hasDirectTenantApiAccess(request.method, url.pathname, generation)
  );
}

/** Only module authentication middleware may authorize automatic replay. */
const sessionOptions: Parameters<typeof createSessionFetch>[0] = {
  recovery: tenantSessionRecovery,
  isAllowedRequest: isTenantApiRequest,
  isExpired: async (response, request) => {
    if (response.status !== 401 || !isTenantApiRequest(request)) return false;
    let body: unknown;
    try {
      body = await response.clone().json();
    } catch {
      return false;
    }
    return (
      typeof body === 'object' &&
      body !== null &&
      'code' in body &&
      body.code === 40100
    );
  },
};
const fetchWithSession = createSessionFetch(sessionOptions);

function fetchGrantedRoute(request: Request): Promise<Response> {
  let sent = false;
  const fetchRegistered = createSessionFetch({
    ...sessionOptions,
    fetch: async (attempt) => {
      if (sent) {
        const replaySession = getSessionSnapshot();
        // The rotated bearer may have different grants for this route.
        await useUserStore().info();
        tenantSessionRecovery.assertCurrent(replaySession);
        if (!isTenantApiRequest(attempt)) {
          throw new Error('The request API origin or audience is invalid.');
        }
      }
      sent = true;
      return fetch(attempt);
    },
  });
  return fetchRegistered(request);
}

export async function tenantSessionFetch(request: Request): Promise<Response> {
  assertSessionGeneration(getSessionSnapshot().generation);
  const response = await (isVersionedTenantPath(new URL(request.url).pathname)
    ? fetchWithSession(request)
    : fetchGrantedRoute(request));
  const data = response.headers.get('content-type')?.includes('json')
    ? await response.clone().json().catch(() => undefined)
    : undefined;
  const envelopeFailed = typeof data?.code === 'number' && data.code !== 20000;
  if (envelopeFailed || (!response.ok && response.headers.has('X-Trace-Id'))) {
    ElMessage.error(
      formatRequestError('请求失败，请稍后重试', {
        status: response.status,
        headers: response.headers,
        data,
      }, (errorCode, fallback) => errorCode ? fallback : '请求失败，请稍后重试')
    );
  }
  return response;
}

export default tenantSessionFetch;
