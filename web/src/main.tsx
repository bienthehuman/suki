import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { RouterProvider } from 'react-router';
import { router } from './router';
import { applyTheme, storedTheme } from './lib/theme';
import './styles/theme.css';

applyTheme(storedTheme()); // before the first paint, so a chosen theme never flashes

const root = document.getElementById('root');
if (root === null) {
  throw new Error('The page has no #root element.');
}

createRoot(root).render(
  <StrictMode>
    <RouterProvider router={router} />
  </StrictMode>,
);
