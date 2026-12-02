import { afterEach, expect, it, vi } from 'vitest';
import { api, ApiProblem } from './api';

const json = (status: number, body: unknown) =>
  new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/problem+json' } });

afterEach(() => {
  vi.unstubAllGlobals();
  document.cookie = 'XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT';
});

it('turns a problem into an ApiProblem with its slug and field messages', async () => {
  vi.stubGlobal(
    'fetch',
    vi.fn().mockResolvedValue(
      json(422, {
        type: 'http://x/problems/validation',
        title: 'Validation failed',
        detail: 'Bad.',
        errors: { email: ['Wrong.'] },
      }),
    ),
  );
  document.cookie = 'XSRF-TOKEN=t';

  const error = await api('POST', '/auth/login', {}).catch((e: unknown) => e);
  expect(error).toBeInstanceOf(ApiProblem);
  expect([
    (error as ApiProblem).slug,
    (error as ApiProblem).field('email'),
    (error as ApiProblem).field('password'),
  ]).toEqual(['validation', 'Wrong.', undefined]);
});

it('fetches a new CSRF token once when the old one expired (419), then retries', async () => {
  document.cookie = 'XSRF-TOKEN=old';
  const fetch = vi
    .fn()
    .mockResolvedValueOnce(json(419, { type: 'x/csrf-token-mismatch' }))
    .mockResolvedValueOnce(new Response(null, { status: 204 })) // /sanctum/csrf-cookie
    .mockResolvedValueOnce(new Response(null, { status: 204 }));
  vi.stubGlobal('fetch', fetch);

  await expect(api('POST', '/auth/logout')).resolves.toBeUndefined();
  expect(fetch.mock.calls.map((c) => c[0])).toEqual([
    '/api/v1/auth/logout',
    '/sanctum/csrf-cookie',
    '/api/v1/auth/logout',
  ]);
  expect((fetch.mock.calls[0]![1] as RequestInit).headers).toMatchObject({ 'X-XSRF-TOKEN': 'old' });
});

it('reports no connection as its own problem', async () => {
  vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('Failed to fetch')));

  await expect(api('GET', '/me')).rejects.toMatchObject({ status: 0, slug: 'network' });
});
