import { lazy, Suspense, type ReactNode } from 'react';
import { createBrowserRouter, Navigate, useLocation, type RouteObject } from 'react-router';
import { AppShell } from './components/AppShell';
import { Skeleton } from './components/Skeleton';
import { can, useMe } from './lib/auth';
import { SECTIONS, startPath } from './lib/nav';
import { ErrorPage } from './pages/ErrorPage';
import { Forbidden } from './pages/Forbidden';
import { NotFound } from './pages/NotFound';
import { Catalog, CartPage } from './pages/Catalog';
import { OrderDetail, Orders } from './pages/Orders';
import { Approvals } from './pages/Approvals';
import { CustomerDetail, Customers } from './pages/Customers';
import { PickListDetail, PickLists } from './pages/PickLists';
import { Stock, StockEntry } from './pages/Stock';
import { StockHistory } from './pages/StockHistory';
import { AuditLog } from './pages/admin/AuditLog';
import { RecordReturn, ReturnDetail, Returns } from './pages/Returns';
import { TransferDetail, Transfers } from './pages/Transfers';
import { PriceListDetail, PriceLists } from './pages/admin/PriceLists';
import { ImportProducts } from './pages/admin/ImportProducts';
import { Products } from './pages/admin/Products';
import { AgingReportPage, LowStockReportPage, Reports, SalesReportPage, StalePendingReportPage } from './pages/Reports';
import { Users } from './pages/admin/Users';
import { InvoiceDetail, Invoices } from './pages/Invoices';
import { Warehouses } from './pages/admin/Warehouses';
import { SectionPage } from './pages/SectionPage';
import { SignIn } from './pages/SignIn';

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

/** Everything behind sign-in. Without a session, the sign-in page, then back here. */
function SignedIn() {
  const me = useMe();
  const location = useLocation();

  if (me.isPending) {
    return (
      <div aria-busy="true" aria-label="Loading" className="flex flex-col gap-3 p-6">
        <Skeleton className="w-40" />
        <Skeleton className="w-full max-w-xl" />
      </div>
    );
  }
  if (me.isError) throw me.error; // the error page shows the server's words
  if (me.data === null) {
    return <Navigate to={`/login?next=${encodeURIComponent(location.pathname + location.search)}`} replace />;
  }

  return <AppShell user={me.data} />;
}

function StartPage() {
  const me = useMe();
  return me.data ? <Navigate to={startPath(me.data)} replace /> : null;
}

/** The API refuses what a role can't do anyway; this keeps the screen from offering it. */
function Allowed({ anyOf, children }: { anyOf: string[]; children: ReactNode }) {
  const user = useMe().data;
  return user && anyOf.some((p) => can(user, p)) ? children : <Forbidden />;
}

/** Screens that are built. The rest show which batch builds them. */
const BUILT: Record<string, ReactNode> = {
  '/invoices': <Invoices />,
  '/users': <Users />,
  '/catalog': <Catalog />,
  '/orders': <Orders />,
  '/approvals': <Approvals />,
  '/customers': <Customers />,
  '/pick-lists': <PickLists />,
  '/stock': <Stock />,
  '/transfers': <Transfers />,
  '/returns': <Returns />,
  '/products': <Products />,
  '/price-lists': <PriceLists />,
  '/warehouses': <Warehouses />,
  '/audit-log': <AuditLog />,
  '/reports': <Reports />,
};

const routes: RouteObject[] = [
  { path: '/login', element: <SignIn />, errorElement: <ErrorPage /> },
  // Behind the constant, so a build without the style guide drops the page entirely.
  ...(STYLE_GUIDE ? styleGuideRoutes() : []),
  {
    path: '/',
    element: <SignedIn />,
    errorElement: <ErrorPage />,
    children: [
      { index: true, element: <StartPage /> },
      ...SECTIONS.map((section) => ({
        path: section.path.slice(1),
        element: <Allowed anyOf={section.anyOf}>{BUILT[section.path] ?? <SectionPage section={section} />}</Allowed>,
      })),
      {
        path: 'orders/:id',
        element: (
          <Allowed anyOf={['orders.view']}>
            <OrderDetail />
          </Allowed>
        ),
      },
      {
        path: 'invoices/:id',
        element: (
          <Allowed anyOf={['invoices.view']}>
            <InvoiceDetail />
          </Allowed>
        ),
      },
      {
        path: 'customers/:id',
        element: (
          <Allowed anyOf={['customers.view']}>
            <CustomerDetail />
          </Allowed>
        ),
      },
      {
        path: 'pick-lists/:id',
        element: (
          <Allowed anyOf={['pick_lists.work', 'pick_lists.assign']}>
            <PickListDetail />
          </Allowed>
        ),
      },
      {
        path: 'stock/products/:id',
        element: (
          <Allowed anyOf={['stock.view']}>
            <StockHistory />
          </Allowed>
        ),
      },
      {
        path: 'products/import',
        element: (
          <Allowed anyOf={['imports.run']}>
            <ImportProducts />
          </Allowed>
        ),
      },
      {
        path: 'reports/sales',
        element: (
          <Allowed anyOf={['reports.view']}>
            <SalesReportPage />
          </Allowed>
        ),
      },
      {
        path: 'reports/ar-aging',
        element: (
          <Allowed anyOf={['reports.view']}>
            <AgingReportPage />
          </Allowed>
        ),
      },
      {
        path: 'reports/low-stock',
        element: (
          <Allowed anyOf={['reports.view']}>
            <LowStockReportPage />
          </Allowed>
        ),
      },
      {
        path: 'reports/stale-pending',
        element: (
          <Allowed anyOf={['reports.view']}>
            <StalePendingReportPage />
          </Allowed>
        ),
      },
      {
        path: 'stock/receive',
        element: (
          <Allowed anyOf={['stock.receive']}>
            <StockEntry kind="receive" />
          </Allowed>
        ),
      },
      {
        path: 'stock/count',
        element: (
          <Allowed anyOf={['stock.count']}>
            <StockEntry kind="count" />
          </Allowed>
        ),
      },
      {
        path: 'returns/new',
        element: (
          <Allowed anyOf={['returns.record']}>
            <RecordReturn />
          </Allowed>
        ),
      },
      {
        path: 'returns/:id',
        element: (
          <Allowed anyOf={['returns.record', 'returns.approve']}>
            <ReturnDetail />
          </Allowed>
        ),
      },
      {
        path: 'transfers/:id',
        element: (
          <Allowed anyOf={['transfers.manage', 'transfers.ship']}>
            <TransferDetail />
          </Allowed>
        ),
      },
      {
        path: 'price-lists/:id',
        element: (
          <Allowed anyOf={['price_lists.manage']}>
            <PriceListDetail />
          </Allowed>
        ),
      },
      {
        path: 'cart',
        element: (
          <Allowed anyOf={['orders.create']}>
            <CartPage />
          </Allowed>
        ),
      },
    ],
  },
  { path: '*', element: <NotFound /> },
];

export const router = createBrowserRouter(routes);
