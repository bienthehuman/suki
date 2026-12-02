/// <reference types="vitest/config" />
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import { defineConfig } from 'vite';

// The dev server proxies the API, so the browser sees one origin and Sanctum's
// same-site cookies work as they will in production.
const api = process.env.API_PROXY ?? 'http://app:8000';

/** The production CSP for the web app (docker/prod/Caddyfile; a test keeps the two equal). The preview sends it too, so e2e catches a violation before production does. */
export const WEB_CSP =
  "default-src 'self'; script-src 'self'; style-src 'self' 'sha256-38RhXrc7EdReTKsOm23ZPOCUgniTUUcjky8QOOrQx6o='; img-src 'self'; font-src 'self'; connect-src 'self'; object-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'";

export default defineConfig({
  plugins: [react(), tailwindcss()],
  server: {
    proxy: { '/api': api, '/sanctum': api, '/up': api },
  },
  preview: {
    proxy: { '/api': api, '/sanctum': api, '/up': api },
    headers: { 'Content-Security-Policy': WEB_CSP, 'Referrer-Policy': 'same-origin' },
  },
  build: { sourcemap: true },
  test: {
    include: ['src/**/*.test.{ts,tsx}', 'tests/**/*.test.ts'],
    environment: 'jsdom',
  },
});
