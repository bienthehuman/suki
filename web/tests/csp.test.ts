// @vitest-environment node
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { expect, it } from 'vitest';
import { WEB_CSP } from '../vite.config';

it('previews with the same content security policy that production serves', () => {
  const caddy = readFileSync(resolve(import.meta.dirname, '../../docker/prod/Caddyfile'), 'utf8');
  expect(caddy).toContain(`Content-Security-Policy "${WEB_CSP}"`);
});
