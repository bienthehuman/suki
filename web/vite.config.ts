/// <reference types="vitest/config" />
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import { defineConfig } from 'vite';

// The dev server proxies the API, so the browser sees one origin and Sanctum's
// same-site cookies work as they will in production.
const api = process.env.API_PROXY ?? 'http://app:8000';

export default defineConfig({
  plugins: [react(), tailwindcss()],
  server: {
    proxy: { '/api': api, '/sanctum': api, '/up': api },
  },
  build: { sourcemap: true },
  test: {
    include: ['src/**/*.test.{ts,tsx}', 'tests/**/*.test.ts'],
    environment: 'jsdom',
  },
});
