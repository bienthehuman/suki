import { useState, type FormEvent } from 'react';
import { Form } from 'react-aria-components';
import { Navigate, useSearchParams } from 'react-router';
import { Banner } from '../components/Banner';
import { Button } from '../components/Button';
import { TextField } from '../components/TextField';
import { ApiProblem } from '../lib/api';
import { useMe, useSignIn } from '../lib/auth';
import { startPath } from '../lib/nav';
import { usePageTitle } from '../lib/title';

/** Only paths inside the app, so a crafted link can't send someone elsewhere after signing in. */
export function safeNext(next: string | null): string | null {
  return next !== null && next.startsWith('/') && !next.startsWith('//') && !next.startsWith('/login') ? next : null;
}

export function SignIn() {
  usePageTitle('Sign in');
  const [params] = useSearchParams();
  const me = useMe();
  const signIn = useSignIn();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const next = safeNext(params.get('next'));

  if (me.data) {
    return <Navigate to={next ?? startPath(me.data)} replace />;
  }

  const problem = signIn.error instanceof ApiProblem ? signIn.error : null;
  const fieldErrors = problem?.status === 422;

  const submit = (e: FormEvent) => {
    e.preventDefault();
    signIn.mutate({ email, password });
  };

  return (
    <main className="flex min-h-dvh items-start justify-center px-4 py-16 sm:items-center">
      <div className="flex w-full max-w-sm flex-col gap-6">
        <div className="flex flex-col gap-1">
          <p className="text-2xl font-bold">Suki</p>
          <p className="text-fg-muted">Ordering and stock for wholesale suppliers.</p>
        </div>
        <div className="flex flex-col gap-5 rounded-md border border-border bg-surface p-6">
          <h1 className="text-lg font-semibold">Sign in</h1>
          {problem !== null && !fieldErrors && (
            <Banner tone="danger" title={problem.status === 429 ? 'Too many attempts.' : "You couldn't be signed in."}>
              {problem.detail}
            </Banner>
          )}
          <Form onSubmit={submit} validationBehavior="aria" className="flex flex-col gap-4">
            <TextField
              label="Email"
              type="email"
              name="email"
              autoComplete="username"
              isRequired
              value={email}
              onChange={setEmail}
              error={fieldErrors ? problem.field('email') : undefined}
            />
            <TextField
              label="Password"
              type="password"
              name="password"
              autoComplete="current-password"
              isRequired
              value={password}
              onChange={setPassword}
              error={fieldErrors ? problem.field('password') : undefined}
            />
            <Button type="submit" variant="primary" size="lg" loading={signIn.isPending} className="mt-2 w-full">
              Sign in
            </Button>
          </Form>
        </div>
      </div>
    </main>
  );
}
