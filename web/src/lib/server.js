import 'server-only';
import { cache } from 'react';
import { cookies } from 'next/headers';
import { notFound, redirect } from 'next/navigation';

export const API_URL = process.env.API_URL ?? 'http://127.0.0.1:8080';
export const SESSION_COOKIE = 'sproutdesk_session';

export const homeFor = (role) => ({ admin: '/dashboard', teacher: '/register', parent: '/children' })[role];

/** Reads from the PHP API inside a server component, as the signed-in user. */
export async function read(path) {
  const token = (await cookies()).get(SESSION_COOKIE)?.value;
  if (!token) redirect('/login');

  const response = await fetch(`${API_URL}${path}`, {
    headers: { Authorization: `Bearer ${token}` },
    cache: 'no-store',
  });
  if (response.status === 401) redirect('/login');
  if (response.status === 403 || response.status === 404) notFound();
  if (!response.ok) throw new Error(`API answered ${response.status} for ${path}`);
  return response.json();
}

/** cache() means the layout and the page share one /me request per render. */
export const currentUser = cache(() => read('/me'));
