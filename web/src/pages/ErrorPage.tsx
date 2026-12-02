import { RotateCw } from 'lucide-react';
import { useRouteError } from 'react-router';
import { Banner } from '../components/Banner';
import { Button } from '../components/Button';
import { ApiProblem } from '../lib/api';
import { usePageTitle } from '../lib/title';

/** Anything a screen didn't handle itself. Shows the server's own words when there are some. */
export function ErrorPage() {
  usePageTitle('Something went wrong');
  const error = useRouteError();
  const detail = error instanceof ApiProblem ? error.detail : 'The page hit an error it could not recover from.';

  return (
    <main className="mx-auto max-w-2xl px-6 py-16">
      <h1 className="sr-only">Something went wrong</h1>
      <Banner
        tone="danger"
        title="Something went wrong."
        action={
          <Button icon={<RotateCw aria-hidden className="size-4" />} onPress={() => window.location.reload()}>
            Reload
          </Button>
        }
      >
        {detail}
      </Banner>
    </main>
  );
}
