/** Keep a request and its corrective fetch in the same cancellation boundary. */
export default async function loadClampedPage<T>(
  page: number,
  pageSize: number,
  signal: AbortSignal,
  load: (page: number) => Promise<{
    items: readonly T[];
    total: number;
    page?: number;
    pageSize?: number;
  }>
) {
  let next = page;
  for (;;) {
    const result = await load(next);
    signal.throwIfAborted();
    const size = result.pageSize ?? pageSize;
    const last = Math.max(1, Math.ceil(result.total / size));
    if (result.total === 0) return { ...result, items: [], page: 1, pageSize: size };
    const actual = result.page ?? next;
    if (actual <= last && (actual === next || result.items.length > 0)) {
      return { ...result, page: actual, pageSize: size };
    }
    if (last >= next) return { ...result, page: next, pageSize: size };
    next = last;
  }
}
