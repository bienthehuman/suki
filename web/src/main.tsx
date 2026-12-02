import { MutationCache, QueryCache, QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { RouterProvider } from 'react-router';
import { ApiProblem } from './lib/api';
import { applyTheme, storedTheme } from './lib/theme';
import { router } from './router';
import './styles/theme.css';

applyTheme(storedTheme()); // before the first paint, so a chosen theme never flashes

/** A 401 anywhere means the session ended: forget the user, and the router sends them to sign in. */
const signedOut = (error: unknown) => {
  if (error instanceof ApiProblem && error.status === 401) client.setQueryData(['me'], null);
};

const client: QueryClient = new QueryClient({
  queryCache: new QueryCache({ onError: signedOut }),
  mutationCache: new MutationCache({ onError: signedOut }),
  defaultOptions: {
    queries: {
      // Only a network failure or a 5xx is worth retrying; a 4xx will answer the same.
      retry: (count, error) =>
        count < 2 && (!(error instanceof ApiProblem) || error.status === 0 || error.status >= 500),
    },
  },
});

const root = document.getElementById('root');
if (root === null) {
  throw new Error('The page has no #root element.');
}

createRoot(root).render(
  <StrictMode>
    <QueryClientProvider client={client}>
      <RouterProvider router={router} />
    </QueryClientProvider>
  </StrictMode>,
);
