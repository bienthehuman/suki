import { useEffect } from 'react';
import { EmptyState } from '../components/EmptyState';

/** One page for "missing" and "not yours": the API answers both the same way (docs/RBAC.md). */
export function NotFound() {
  useEffect(() => {
    document.title = 'Not found · Suki';
  }, []);

  return (
    <main className="mx-auto max-w-2xl px-6 py-16">
      <h1 className="sr-only">Not found</h1>
      <EmptyState title="There's nothing here." action={<a href="/">Go to your start page</a>}>
        It may have been removed, or the link is wrong.
      </EmptyState>
    </main>
  );
}
