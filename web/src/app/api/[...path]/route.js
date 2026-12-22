import { cookies } from 'next/headers';
import { API_URL, SESSION_COOKIE } from '@/lib/server';
import { isSameOrigin } from '@/lib/origin.mjs';

// The browser never talks to PHP directly and never sees the session token: this Node.js
// handler reads the HTTP-only cookie and forwards the request with a Bearer header.
async function forward(request, { params }) {
  if (request.method !== 'GET' && !isSameOrigin(request.headers)) {
    return Response.json({ error: 'This request came from another site.' }, { status: 403 });
  }

  const { path } = await params;
  const token = (await cookies()).get(SESSION_COOKIE)?.value;
  const url = `${API_URL}/${path.map(encodeURIComponent).join('/')}${new URL(request.url).search}`;

  try {
    const response = await fetch(url, {
      method: request.method,
      headers: { 'Content-Type': 'application/json', ...(token && { Authorization: `Bearer ${token}` }) },
      body: request.method === 'GET' ? undefined : await request.text(),
      cache: 'no-store',
      signal: AbortSignal.timeout(10_000),
    });
    return new Response(response.body, {
      status: response.status,
      headers: { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' },
    });
  } catch (error) {
    console.error('API request failed', request.method, url, error);
    return Response.json({ error: 'The server is not answering. Try again in a minute.' }, { status: 502 });
  }
}

export { forward as GET, forward as POST, forward as PATCH, forward as DELETE };
