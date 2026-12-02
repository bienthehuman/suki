import js from '@eslint/js';
import tailwind from 'eslint-plugin-better-tailwindcss';
import reactHooks from 'eslint-plugin-react-hooks';
import globals from 'globals';
import tseslint from 'typescript-eslint';

export default tseslint.config(
  { ignores: ['dist', 'coverage', 'playwright-report', 'test-results'] },
  js.configs.recommended,
  ...tseslint.configs.strict,
  {
    files: ['**/*.{ts,tsx}'],
    languageOptions: { globals: { ...globals.browser, ...globals.node } },
    plugins: { 'react-hooks': reactHooks, 'better-tailwindcss': tailwind },
    settings: { 'better-tailwindcss': { entryPoint: 'src/styles/theme.css' } },
    rules: {
      ...reactHooks.configs.recommended.rules,
      ...tailwind.configs.correctness.rules,
      // Only Suki's tokens exist (docs/DESIGN_SYSTEM.md). Arbitrary values would bypass them.
      'better-tailwindcss/no-restricted-classes': [
        'error',
        {
          restrict: [
            { pattern: '\\[.*\\]', message: 'Arbitrary values bypass the design tokens: "{0}". Add a token instead.' },
          ],
        },
      ],
    },
  },
  {
    // Tests read tables they just checked the shape of.
    files: ['tests/**', 'e2e/**', '**/*.test.{ts,tsx}'],
    rules: { '@typescript-eslint/no-non-null-assertion': 'off' },
  },
);
