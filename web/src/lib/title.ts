import { useEffect } from 'react';

/** Every route names itself in the tab (docs/BUILD_PLAN.md, product shell checklist). */
export function usePageTitle(title: string): void {
  useEffect(() => {
    document.title = title === 'Suki' ? title : `${title} · Suki`;
  }, [title]);
}
