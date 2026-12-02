import { lazy, Suspense } from 'react';
import { createBrowserRouter, type RouteObject } from 'react-router';
import { Home } from './pages/Home';
import { NotFound } from './pages/NotFound';

/** Built into local and demo builds only (docs/DESIGN_SYSTEM.md); a production build leaves the page out. */
export const STYLE_GUIDE = import.meta.env.DEV || import.meta.env.VITE_STYLE_GUIDE === 'true';

function styleGuideRoutes(): RouteObject[] {
  const StyleGuide = lazy(() => import('./pages/StyleGuide').then((m) => ({ default: m.StyleGuide })));

  return [
    {
      path: '/style-guide',
      element: (
        <Suspense fallback={null}>
          <StyleGuide />
        </Suspense>
      ),
    },
  ];
}

const routes: RouteObject[] = [
  { path: '/', element: <Home styleGuide={STYLE_GUIDE} /> },
  // Behind the constant, so a build without the style guide drops the page entirely.
  ...(STYLE_GUIDE ? styleGuideRoutes() : []),
  { path: '*', element: <NotFound /> },
];

export const router = createBrowserRouter(routes);
