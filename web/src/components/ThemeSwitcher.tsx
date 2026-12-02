import { Monitor, Moon, Sun } from 'lucide-react';
import { useState } from 'react';
import { ToggleButton, ToggleButtonGroup, type Key } from 'react-aria-components';
import { applyTheme, storedTheme, type ThemeChoice } from '../lib/theme';

const OPTIONS: { id: ThemeChoice; label: string; Icon: typeof Sun }[] = [
  { id: 'system', label: 'System', Icon: Monitor },
  { id: 'light', label: 'Light', Icon: Sun },
  { id: 'dark', label: 'Dark', Icon: Moon },
];

export function ThemeSwitcher() {
  const [choice, setChoice] = useState<ThemeChoice>(storedTheme);

  return (
    <ToggleButtonGroup
      aria-label="Theme"
      selectionMode="single"
      disallowEmptySelection
      selectedKeys={[choice]}
      onSelectionChange={(keys: Set<Key>) => {
        const next = [...keys][0] as ThemeChoice;
        applyTheme(next);
        setChoice(next);
      }}
      className="inline-flex rounded-sm border border-border-strong bg-surface p-0.5"
    >
      {OPTIONS.map(({ id, label, Icon }) => (
        <ToggleButton
          key={id}
          id={id}
          className="inline-flex h-7 items-center gap-1.5 rounded-sm px-2 text-sm text-fg-muted hover:text-fg selected:bg-accent-soft selected:text-accent-text"
        >
          <Icon aria-hidden className="size-4" />
          {label}
        </ToggleButton>
      ))}
    </ToggleButtonGroup>
  );
}
