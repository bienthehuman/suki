import { createContext, useContext } from 'react';
import type { Role } from './auth';

/** docs/DESIGN_SYSTEM.md › Density and touch: staff screens are dense; buyers and the warehouse get bigger targets. */
export type Density = 'staff' | 'customer' | 'warehouse';

export const DensityContext = createContext<Density>('staff');

export const useDensity = () => useContext(DensityContext);

export function densityFor(role: Role): Density {
  return role === 'customer' ? 'customer' : role === 'warehouse' ? 'warehouse' : 'staff';
}
