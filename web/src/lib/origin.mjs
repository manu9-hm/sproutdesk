/**
 * CSRF check for anything that changes data. Browsers always send Origin on these
 * requests, and another site cannot fake it.
 */
export function isSameOrigin(headers) {
  const origin = headers.get('origin');
  const host = headers.get('x-forwarded-host') ?? headers.get('host');
  if (!origin || !host) return false;
  try {
    return new URL(origin).host === host;
  } catch {
    return false;
  }
}
