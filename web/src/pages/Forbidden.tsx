import { Link } from 'react-router';
import { EmptyState } from '../components/EmptyState';
import { usePageTitle } from '../lib/title';

/** A screen this role can't use. Navigation never offers it, so this is a typed or old link. */
export function Forbidden() {
  usePageTitle('No access');

  return (
    <div className="flex flex-col gap-6">
      <h1 className="sr-only">No access</h1>
      <EmptyState title="You don't have access to this." action={<Link to="/">Go to your start page</Link>}>
        Your role doesn't include this screen. Ask an admin if you need it.
      </EmptyState>
    </div>
  );
}
