'use client';

import { useCallback, useState, useTransition } from 'react';
import { useRouter } from 'next/navigation';

const OFFLINE = { ok: false, error: 'Could not reach the server. Check your connection and try again.', fields: {} };

export async function send(method, url, body) {
  try {
    const response = await fetch(url, {
      method,
      headers: { 'Content-Type': 'application/json' },
      body: body === undefined ? undefined : JSON.stringify(body),
    });
    const data = await response.json();
    return response.ok
      ? { ok: true, data }
      : { ok: false, status: response.status, error: data.error ?? OFFLINE.error, fields: data.fields ?? {} };
  } catch {
    return OFFLINE;
  }
}

/**
 * Sends a change, keeps its errors for the form, and refreshes the server-rendered
 * page. `pending` stays true until the fresh data is on screen. `optimistic` may call
 * a useOptimistic setter; React undoes it when the transition ends.
 */
export function useAction() {
  const router = useRouter();
  const [failure, setFailure] = useState({ error: null, fields: {} });
  const [pending, startTransition] = useTransition();

  const run = useCallback(
    (method, path, body, onDone, optimistic) => {
      startTransition(async () => {
        optimistic?.();
        setFailure({ error: null, fields: {} });
        const result = await send(method, `/api${path}`, body);
        if (result.status === 401) {
          router.push('/login');
          return;
        }
        if (!result.ok) {
          setFailure(result);
          return;
        }
        onDone?.(result.data);
        startTransition(() => router.refresh());
      });
    },
    [router],
  );

  return { run, pending, error: failure.error, fields: failure.fields };
}
