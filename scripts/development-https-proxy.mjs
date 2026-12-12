import { timingSafeEqual } from 'node:crypto';

const proofHeader = 'x-peanut-dev-https-proof';

/**
 * The private ingress proof is consumed only by the development proxy.
 * The ordinary forwarding headers are not authentication evidence.
 */
export function developmentApiProxy(target, proof = '') {
  const upstream = new URL(target);
  const localBackend =
    ['http:', 'https:'].includes(upstream.protocol) &&
    ['127.0.0.1', '[::1]'].includes(upstream.hostname);
  const configured = localBackend && /^[a-f0-9]{64}$/.test(proof);

  return {
    target,
    changeOrigin: false,
    bypass(request) {
      const supplied = request.headers[proofHeader];
      delete request.headers[proofHeader];
      // Vite calls bypass before http-proxy sends the upstream request.
      // Never relay a private proof to another host or an unverified ingress.
      if (!configured) return;
      const verifiedIngress =
        request.headers['x-forwarded-proto'] === 'https' &&
        typeof supplied === 'string' &&
        /^[a-f0-9]{64}$/.test(supplied) &&
        timingSafeEqual(Buffer.from(supplied), Buffer.from(proof));
      if (request.socket.encrypted === true || verifiedIngress) {
        request.headers['x-forwarded-proto'] = 'https';
        request.headers[proofHeader] = proof;
      }
    },
  };
}
