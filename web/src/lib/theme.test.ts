import { beforeEach, expect, it } from 'vitest';
import { applyTheme, storedTheme } from './theme';

beforeEach(() => {
  localStorage.clear();
  document.documentElement.removeAttribute('data-theme');
});

it('follows the OS until a theme is chosen, then remembers it', () => {
  expect(storedTheme()).toBe('system');

  applyTheme('dark');
  expect(document.documentElement.dataset.theme).toBe('dark');
  expect(storedTheme()).toBe('dark');

  applyTheme('system');
  expect(document.documentElement.hasAttribute('data-theme')).toBe(false);
  expect(storedTheme()).toBe('system');
});
