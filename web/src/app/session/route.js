import { cookies } from 'next/headers';
import { API_URL, SESSION_COOKIE, homeFor } from '@/lib/server';
import { isSameOrigin } from '@/lib/origin.mjs';

const refused = () => Response.json({ error: 'This request came from another site.' }, { status: 403 });

/** Sign in: swaps email and password for a token, and keeps the token in an HTTP-only cookie. */
export async function POST(request) {
  if (!isSameOrigin(request.headers)) return refused();
  let response;
  try {
    response = await fetch(`${API_URL}/auth/login`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: await request.text(),
      signal: AbortSignal.timeout(10_000),
    });
  } catch (error) {
    console.error('Sign-in request failed', error);
    return Response.json({ error: 'The server is not answering. Try again in a minute.' }, { status: 502 });
  }
  const data = await response.json();
  if (!response.ok) return Response.json(data, { status: response.status });

  const protocol = request.headers.get('x-forwarded-proto') ?? new URL(request.url).protocol;
  (await cookies()).set(SESSION_COOKIE, data.token, {
    httpOnly: true,
    sameSite: 'lax',
    secure: protocol.startsWith('https'),
    path: '/',
    maxAge: 12 * 60 * 60,
  });
  return Response.json({ home: homeFor(data.user.role) });
}

export async function DELETE(request) {
  if (!isSameOrigin(request.headers)) return refused();
  const jar = await cookies();
  const token = jar.get(SESSION_COOKIE)?.value;
  if (token) {
    // The cookie goes either way; if this fails the session still expires by itself.
    await fetch(`${API_URL}/auth/logout`, { method: 'POST', headers: { Authorization: `Bearer ${token}` } }).catch(console.error);
    jar.delete(SESSION_COOKIE);
  }
  return Response.json({ ok: true });
}
