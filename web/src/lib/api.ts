/**
 * The one way the web client talks to the API: same-origin cookies, Sanctum's CSRF
 * token, and problem details (docs/API.md) turned into an ApiProblem.
 */
export class ApiProblem extends Error {
  constructor(
    readonly status: number,
    /** The last part of the problem's `type` URI, e.g. "validation" or "stale-draft". */
    readonly slug: string,
    readonly title: string,
    readonly detail: string,
    /** Field => messages, for 422s; other problem types may carry their own data here. */
    readonly errors: Record<string, unknown>,
  ) {
    super(detail);
  }

  /** The first message for a field, as the form shows it. */
  field(name: string): string | undefined {
    const messages = this.errors[name];
    return Array.isArray(messages) && typeof messages[0] === 'string' ? messages[0] : undefined;
  }
}

type Method = 'GET' | 'POST' | 'PUT' | 'DELETE';

function xsrfToken(): string | undefined {
  const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
  return match?.[1] === undefined ? undefined : decodeURIComponent(match[1]);
}

/** Sets the XSRF-TOKEN cookie that every write sends back. */
export async function csrfCookie(): Promise<void> {
  await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' });
}

/**
 * A random UUID (v4). crypto.randomUUID exists only on HTTPS and localhost; getRandomValues
 * works everywhere.
 */
export function uuid(): string {
  const b = crypto.getRandomValues(new Uint8Array(16));
  b[6] = ((b[6] ?? 0) & 0x0f) | 0x40;
  b[8] = ((b[8] ?? 0) & 0x3f) | 0x80;
  const hex = Array.from(b, (x) => x.toString(16).padStart(2, '0')).join('');
  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

async function send(method: Method, path: string, body?: unknown, key?: string): Promise<Response> {
  const headers: Record<string, string> = { Accept: 'application/json' };
  // Warehouse POSTs need one (docs/API.md, "Idempotency"); the rest ignore it.
  if (key !== undefined) headers['Idempotency-Key'] = key;
  // A FormData body (a file upload) sets its own multipart Content-Type.
  if (body !== undefined && !(body instanceof FormData)) headers['Content-Type'] = 'application/json';
  const token = xsrfToken();
  if (method !== 'GET' && token !== undefined) headers['X-XSRF-TOKEN'] = token;

  return fetch(`/api/v1${path}`, {
    method,
    headers,
    credentials: 'same-origin',
    ...(body === undefined ? {} : { body: body instanceof FormData ? body : JSON.stringify(body) }),
  });
}

async function problem(response: Response): Promise<ApiProblem> {
  try {
    const p = (await response.json()) as {
      type?: string;
      title?: string;
      detail?: string;
      errors?: Record<string, unknown>;
    };
    return new ApiProblem(
      response.status,
      p.type?.split('/').pop() ?? 'http-error',
      p.title ?? response.statusText,
      p.detail ?? '',
      p.errors ?? {},
    );
  } catch {
    return new ApiProblem(
      response.status,
      response.status >= 500 ? 'server-error' : 'http-error',
      response.statusText,
      'The server answered in a way the app did not expect.',
      {},
    );
  }
}

export async function api<T>(method: Method, path: string, body?: unknown): Promise<T> {
  const response = await request(method, path, body);
  if (response.status === 204) return undefined as T;
  return (await response.json()) as T;
}

/** Fetches a file the API serves only to a signed-in user, and hands it to the browser to save. */
export async function download(path: string, fileName: string): Promise<void> {
  const blob = await (await request('GET', path)).blob();
  const url = URL.createObjectURL(blob);
  const link = Object.assign(document.createElement('a'), { href: url, download: fileName });
  document.body.append(link);
  link.click();
  link.remove();
  // Not at once: some browsers start the save after the click returns.
  setTimeout(() => URL.revokeObjectURL(url), 10_000);
}

async function request(method: Method, path: string, body?: unknown): Promise<Response> {
  if (method !== 'GET' && xsrfToken() === undefined) await csrfCookie();

  // One key per action: a retry of the same request sends the same key.
  const key = method === 'POST' ? uuid() : undefined;
  let response: Response;
  try {
    response = await send(method, path, body, key);
    if (response.status === 419) {
      // The CSRF token expired with the session cookie: fetch a new one and try once more.
      await csrfCookie();
      response = await send(method, path, body, key);
    }
  } catch {
    throw new ApiProblem(
      0,
      'network',
      'No connection',
      "The server couldn't be reached. Check your connection and try again.",
      {},
    );
  }

  if (!response.ok) throw await problem(response);
  return response;
}
