import { Link } from 'react-router';
import { EmptyState } from '../components/EmptyState';
import { usePageTitle } from '../lib/title';

/** One page for "missing" and "not yours": the API answers both the same way (docs/RBAC.md). */
export function NotFound() {
  usePageTitle('Not found');

  return (
    <main className="mx-auto max-w-2xl px-6 py-16">
      <h1 className="sr-only">Not found</h1>
      <EmptyState title="There's nothing here." action={<Link to="/">Go to your start page</Link>}>
        It may have been removed, or the link is wrong.
      </EmptyState>
    </main>
  );
}
