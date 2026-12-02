import { LogOut, Menu, X } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import {
  Button as AriaButton,
  Dialog,
  DialogTrigger,
  Heading,
  Modal,
  ModalOverlay,
  Popover,
} from 'react-aria-components';
import { NavLink, Outlet, useNavigate } from 'react-router';
import { ROLE_LABELS, useSignOut, type User } from '../lib/auth';
import { cn } from '../lib/cn';
import { DensityContext, densityFor } from '../lib/density';
import { sectionsFor } from '../lib/nav';
import { Button } from './Button';
import { ThemeSwitcher } from './ThemeSwitcher';

/**
 * The signed-in layout (docs/DESIGN_SYSTEM.md › Layout): a 240px sidebar with the
 * role's screens, a top bar with the user panel, and the page. Below 1024px the
 * sidebar becomes a drawer.
 */
export function AppShell({ user }: { user: User }) {
  const density = densityFor(user.role);
  const [drawer, setDrawer] = useState(false);

  return (
    <DensityContext value={density}>
      <div className={cn('min-h-dvh lg:flex', density === 'staff' ? 'text-base' : 'text-md')}>
        <aside className="hidden w-60 shrink-0 border-r border-border bg-surface-2 lg:block">
          <div className="sticky top-0 flex max-h-dvh flex-col overflow-y-auto">
            <Wordmark />
            <Nav user={user} />
          </div>
        </aside>

        <div className="flex min-w-0 flex-1 flex-col">
          <header className="sticky top-0 z-10 flex h-12 items-center gap-2 border-b border-border bg-canvas px-4 lg:px-6">
            <DialogTrigger isOpen={drawer} onOpenChange={setDrawer}>
              <AriaButton
                aria-label="Open navigation"
                className="-ml-2 inline-flex size-10 items-center justify-center rounded-sm text-fg-muted hover:bg-surface-2 hover:text-fg lg:hidden"
              >
                <Menu aria-hidden className="size-5" />
              </AriaButton>
              <ModalOverlay isDismissable className="fixed inset-0 z-20 bg-fg/40 lg:hidden">
                <Modal className="h-full w-72 max-w-full border-r border-border bg-surface-2 shadow-float">
                  <Dialog aria-label="Navigation" className="flex h-full flex-col overflow-y-auto outline-none">
                    <div className="flex items-center justify-between pr-2">
                      <Wordmark />
                      <AriaButton
                        slot="close"
                        aria-label="Close navigation"
                        className="inline-flex size-10 items-center justify-center rounded-sm text-fg-muted hover:text-fg"
                      >
                        <X aria-hidden className="size-5" />
                      </AriaButton>
                    </div>
                    <Nav user={user} onNavigate={() => setDrawer(false)} />
                  </Dialog>
                </Modal>
              </ModalOverlay>
            </DialogTrigger>
            <span className="font-bold lg:hidden">Suki</span>
            <div className="ml-auto">
              <UserPanel user={user} />
            </div>
          </header>

          <main className="mx-auto w-full max-w-7xl flex-1 px-4 py-6 lg:px-6">
            <Outlet />
          </main>
        </div>
      </div>
    </DensityContext>
  );
}

function Wordmark() {
  return (
    <div className="flex h-12 items-center px-4">
      <NavLink to="/" className="text-lg font-bold text-fg no-underline">
        Suki
      </NavLink>
    </div>
  );
}

function Nav({ user, onNavigate }: { user: User; onNavigate?: () => void }) {
  return (
    <nav aria-label="Main" className="px-2 pb-4">
      <ul className="flex flex-col gap-0.5">
        {sectionsFor(user).map(({ path, label, icon: Icon }) => (
          <li key={path}>
            <NavLink
              to={path}
              {...(onNavigate !== undefined && { onClick: onNavigate })}
              className={({ isActive }) =>
                cn(
                  'flex h-9 items-center gap-3 rounded-sm px-3 text-fg-muted no-underline hover:bg-surface hover:text-fg pointer-coarse:h-11',
                  isActive && 'bg-accent-soft font-medium text-accent-text hover:bg-accent-soft hover:text-accent-text',
                )
              }
            >
              <Icon aria-hidden className="size-5 shrink-0" />
              {label}
            </NavLink>
          </li>
        ))}
      </ul>
    </nav>
  );
}

function UserPanel({ user }: { user: User }) {
  const signOut = useSignOut();
  const navigate = useNavigate();
  const initials = user.name
    .split(/\s+/)
    .map((w) => w[0] ?? '')
    .join('')
    .slice(0, 2)
    .toUpperCase();

  return (
    <DialogTrigger>
      <AriaButton className="inline-flex h-9 items-center gap-2 rounded-sm px-2 text-fg hover:bg-surface-2">
        <span
          aria-hidden
          className="inline-flex size-7 items-center justify-center rounded-full bg-accent-soft text-xs font-semibold text-accent-text"
        >
          {initials}
        </span>
        {/* The visible name is the button's name (WCAG 2.5.3); on phones only the initials show. */}
        <span className="sr-only">Account: </span>
        <span className="sr-only sm:not-sr-only sm:text-base">{user.name}</span>
      </AriaButton>
      <Popover
        placement="bottom end"
        className="w-72 rounded-md border border-border bg-surface p-4 shadow-float outline-none"
      >
        <Dialog aria-label="Account" className="flex flex-col gap-4 outline-none">
          <div className="flex flex-col gap-0.5">
            <Heading slot="title" className="font-semibold">
              {user.name}
            </Heading>
            <p className="text-sm text-fg-muted">{user.email}</p>
            <p className="text-sm text-fg-muted">{ROLE_LABELS[user.role]}</p>
          </div>
          <Labelled label="Theme">
            <ThemeSwitcher />
          </Labelled>
          <Button
            icon={<LogOut aria-hidden className="size-4" />}
            loading={signOut.isPending}
            onPress={() => signOut.mutate(undefined, { onSettled: () => void navigate('/login') })}
          >
            Sign out
          </Button>
        </Dialog>
      </Popover>
    </DialogTrigger>
  );
}

function Labelled({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="flex flex-col gap-1.5">
      <span className="text-sm text-fg-muted">{label}</span>
      {children}
    </div>
  );
}
