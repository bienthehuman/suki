import { EmptyState } from '../components/EmptyState';
import type { Section } from '../lib/nav';
import { usePageTitle } from '../lib/title';

/** A screen the shell already routes to and guards, until its batch builds it. */
export function SectionPage({ section }: { section: Section }) {
  usePageTitle(section.label);

  return (
    <div className="flex flex-col gap-6">
      <div className="flex flex-col gap-1">
        <h1 className="text-xl font-semibold">{section.label}</h1>
        <p className="text-fg-muted">{section.purpose}</p>
      </div>
      <EmptyState title="This screen isn't built yet.">
        It arrives in batch {section.batch} of the build plan. The API behind it already works.
      </EmptyState>
    </div>
  );
}
