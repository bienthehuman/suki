import { useEffect } from 'react';

/** Until sign-in lands (2A.2): the name, the tagline, and the way to the style guide where it is built in. */
export function Home({ styleGuide }: { styleGuide: boolean }) {
  useEffect(() => {
    document.title = 'Suki';
  }, []);

  return (
    <main className="mx-auto flex max-w-2xl flex-col gap-3 px-6 py-16">
      <h1 className="text-2xl font-bold">Suki</h1>
      <p className="text-md text-fg-muted">Ordering and stock for wholesale suppliers.</p>
      {styleGuide && <a href="/style-guide">Open the style guide</a>}
    </main>
  );
}
