# Design system

> Status: **accepted** (2026-12-02). It had to be accepted before batch 2A started ([BUILD_PLAN.md](BUILD_PLAN.md#phase-2-v1-portfolio-ready)). Items marked **(decision)** are listed in [BUILD_PLAN.md › Decisions to check](BUILD_PLAN.md#decisions-to-check).

## Direction

Agreed on 2026-12-02:

- **Calm and dense.** Suki is a work tool that people sit in all day. The screens are quiet neutrals with one accent, compact tables, and no decoration. The product's character shows in precise details rather than in ornament.
- **Deep green accent.** It fits groceries and stock, and it stays clear of the red, amber and blue that carry error, warning and info.
- **Staff on desktop set the defaults.** Sales reps, managers and admins work at desks, so density, type size and layout are tuned for them. The customer portal and the warehouse screens adapt to phones (see [Density and touch](#density-and-touch)).

What a polished result must never feel like: a marketing site, a dashboard of decorative cards, or a dark neon "tech" theme. The test is that a buyer or clerk who has used any ordering system trusts every control at once.

## Principles

1. **The task leads.** Every screen opens on what the role came to do: a buyer on the catalog and cart, a manager on the approval queue, a picker on their open pick lists. There are no welcome banners and no hero metrics.
2. **Numbers are the content.** Quantities, money, stock and dates are set in tabular figures, right-aligned in tables, and never shortened in a way that hides a value.
3. **Colour means something.** The accent marks primary actions, the current selection and focus. Red, amber and blue mean error, warning and info. Nothing is coloured for decoration.
4. **Show what the server said.** Money is shown as the API formats it (`formatted`); the client never does money arithmetic ([API.md](API.md#other-rules)). Errors show the problem's `detail`, and the client never makes up its own reason.
5. **One vocabulary.** A button, a field, a table and an empty state look the same on every screen and for every role.

## Colour tokens

The strategy is restrained: green-tinted neutrals and one accent. Both themes define every token. The app follows the OS setting by default, and a toggle in the user menu overrides it per device (`localStorage`). Every pair below was measured against WCAG 2.2: **all of them pass**.

| Token | Light | Dark | Used for |
|---|---|---|---|
| `--canvas` | `#f5f7f6` | `#0f1412` | Page background |
| `--surface` | `#ffffff` | `#161c19` | Tables, panels, fields, dialogs |
| `--surface-2` | `#eaeeec` | `#1d2521` | Sidebar, toolbars, table header, hover rows |
| `--border` | `#d3dad6` | `#2e3833` | Dividers and panel edges (decorative, so no contrast minimum) |
| `--border-strong` | `#7d8982` | `#6b7871` | Field and checkbox outlines (3:1 for UI parts) |
| `--fg` | `#16201b` | `#e5ebe8` | Body text, values |
| `--fg-muted` | `#4a5650` | `#b0bbb5` | Labels, secondary columns |
| `--fg-subtle` | `#5f6b65` | `#949f99` | Hints, placeholders, timestamps |
| `--accent` | `#1d6a43` | `#4fbf86` | Primary buttons, links, focus ring, selected nav item |
| `--accent-hover` | `#175736` | `#6ccd9b` | Primary button hover and press |
| `--on-accent` | `#ffffff` | `#08160f` | Text and icons on `--accent` |
| `--accent-soft` / `--accent-text` | `#e2efe7` / `#175736` | `#163024` / `#7fd6a8` | Selected row, success badge |
| `--danger` | `#b42318` | `#f97066` | Destructive buttons, field error outline and message |
| `--danger-soft` / `--danger-text` | `#fdecea` / `#9a1c13` | `#3b1613` / `#fca39c` | Error banner, rejected badge |
| `--warning` | `#b54708` | `#f5a524` | Warning icon |
| `--warning-soft` / `--warning-text` | `#fdf1e3` / `#8a3510` | `#382a0d` / `#f8c56b` | Warning banner, pending badge, low stock |
| `--info` | `#1f5fa6` | `#6aa8f0` | Info icon |
| `--info-soft` / `--info-text` | `#e7eff9` / `#1a4f8a` | `#132741` / `#9cc5f6` | Info banner, in-progress badges |
| `--neutral-soft` / `--neutral-text` | `#eaeeec` / `#3d4842` | `#232c28` / `#c3ccc7` | Draft, cancelled and closed badges |

### Measured contrast

| Pair | Light | Dark | Needed |
|---|---|---|---|
| `--fg` on `--canvas` / `--surface` / `--surface-2` | 15.5 / 16.7 / 14.3 | 15.4 / 14.3 / 13.0 | 4.5 |
| `--fg-muted` on `--canvas` / `--surface` / `--surface-2` | 7.1 / 7.7 / 6.6 | 9.4 / 8.8 / 7.9 | 4.5 |
| `--fg-subtle` on `--canvas` / `--surface` / `--surface-2` | 5.2 / 5.6 / 4.8 | 6.8 / 6.3 / 5.7 | 4.5 |
| `--on-accent` on `--accent` / `--accent-hover` | 6.6 / 8.6 | 8.1 / 9.6 | 4.5 |
| `--accent` (links) on `--surface` / `--canvas` | 6.6 / 6.1 | 7.5 / 8.1 | 4.5 |
| `--accent-text` on `--accent-soft` | 7.2 | 8.2 | 4.5 |
| `--border-strong` on `--surface` / `--canvas` | 3.6 / 3.4 | 3.8 / 4.0 | 3 |
| `--danger-text` on `--danger-soft`; `--danger` on `--surface` | 7.2; 6.6 | 8.3; 6.2 | 4.5 |
| `--warning-text` on `--warning-soft`; `--warning` icon on `--surface` | 7.3; 5.4 | 8.8; 8.5 | 4.5; 3 |
| `--info-text` on `--info-soft`; `--info` on `--surface` | 7.2; 6.5 | 8.4; 7.0 | 4.5 |
| `--neutral-text` on `--neutral-soft` | 8.1 | 8.7 | 4.5 |

A new token or pair is added to this table with its measurement, and the axe gate checks the rendered result.

### Status tones

Every status is shown as a badge with **text**, never colour alone. The badge tone comes from this table, so a status looks the same everywhere.

| Tone | Order | Pick list | Invoice | Transfer | Return | Import |
|---|---|---|---|---|---|---|
| Neutral | `draft`, `cancelled` | `voided` | `void` | `cancelled` | | `pending` |
| Warning | `pending_approval` | | `overdue` | | `pending` | |
| Info | `approved`, `picking`, `packed`, `shipped` | `open` | `open` | `open`, `in_transit` | | `running` |
| Accent (success) | `invoiced` | `picked` | `paid` | `received` | `approved` | `completed` |
| Danger | `rejected` | | | | `rejected` | `failed` |

Success shares the accent's hue. That's deliberate: in this product, "done" and "go" are the same idea, and badges always carry a word. **(decision)**

## Type

- **One family for the interface: Atkinson Hyperlegible Next** (SIL OFL 1.1, variable weight), self-hosted as WOFF2. It was designed for legibility, and it tells apart the characters that SKUs, barcodes and document numbers depend on: `0` and `O`, and `1`, `l` and `I`. A wrong character in `RICE-101` or `SO-2026-000123` is a wrong order. **(decision)**
- **Codes use the system monospace stack** (`ui-monospace, SFMono-Regular, Menlo, Consolas, monospace`): SKUs, barcodes, and order, invoice, transfer and return numbers. It's used for codes only, never as decoration.
- **Numbers use tabular figures** (`font-variant-numeric: tabular-nums`, the `tabular` utility) in tables, totals and quantity fields. Checked in 2A: the font has the OpenType `tnum` feature, which gives every digit the same 632-unit width (they're proportional by default), so no fallback is needed.
- **A fixed rem scale**, ratio about 1.15, with no fluid type. The base is 14px on staff screens and 16px on the customer and warehouse screens (see [Density and touch](#density-and-touch)).

| Token | Size / line height | Weight | Used for |
|---|---|---|---|
| `--text-xs` | 12 / 16 | 500 | Badges, table footnotes |
| `--text-sm` | 13 / 18 | 400 | Dense table cells, hints |
| `--text-base` | 14 / 20 | 400 | Body, fields, buttons (staff) |
| `--text-md` | 16 / 24 | 400 | Body on customer and warehouse screens |
| `--text-lg` | 18 / 26 | 600 | Panel and dialog titles |
| `--text-xl` | 21 / 28 | 600 | Page titles |
| `--text-2xl` | 24 / 32 | 700 | The order or invoice total on its own page |

Weights are 400 for reading, 500 for labels and badges, 600 for titles and 700 for one figure per screen. Text is sentence case everywhere. Headings get more space above than below. Prose runs at most 70ch; tables may be as wide as the data needs.

## Space, size and shape

- **Spacing** is on a 4px grid: `--space-1` 4, `-2` 8, `-3` 12, `-4` 16, `-5` 20, `-6` 24, `-8` 32, `-10` 40, `-12` 48, `-16` 64. A related group uses 4–8, separate groups 16–24, and page sections 32–48.
- **Radius:** 4px on controls, 6px on panels and dialogs, and full on badges and avatars. Nothing else is rounded.
- **Depth:** panels are flat with a `--border` edge. Only things that float use a shadow: menus, popovers, dialogs and toasts.
  - Light: `0 4px 12px rgb(22 32 27 / 0.12), 0 1px 3px rgb(22 32 27 / 0.08)`.
  - Dark: the same offsets at `rgb(0 0 0 / 0.5)`, plus a 1px `--border` outline.
- **Icons:** [Lucide](https://lucide.dev), one stroke width. They're 16px in tables and buttons and 20px in navigation. An icon never stands alone without a label or an `aria-label`.

## Layout

- **Staff shell:** a 240px sidebar (`--surface-2`) for navigation by role, a 48px top bar (search, theme, user menu) and content on `--canvas`. Below 1024px the sidebar collapses to a drawer.
- **Customer shell:** the same parts. The cart is a persistent panel from 1280px up and a page below that.
- **Warehouse screens:** one column with a sticky action bar at the bottom on phones, so the next action (scan, pick, ship) is always within reach.
- **Breakpoints:** 640, 768, 1024, 1280. Layout changes structure at these points (columns, sidebar, table to stacked rows); the type doesn't scale.
- **Tables are the main component.** They have a sticky header and right-aligned numbers. Row actions sit in the last column. A list longer than a page uses the API's cursor pagination with "Load more", never page numbers, which the API doesn't provide. Below 768px, a table becomes stacked rows that keep the same fields in the same order.

## Density and touch

| Context | Base type | Control height | Table row |
|---|---|---|---|
| Staff screens (default) | 14px | 32px | 36px |
| Customer portal | 16px | 40px | 44px |
| Warehouse screens | 16px | 48px | 52px |
| Any screen with `pointer: coarse` | at least 16px in fields | at least 44px | at least 44px |

Fields are never below 16px on touch devices, so iOS doesn't zoom on focus. Warehouse screens are used standing up, often with a scanner in one hand. They have no hover-only affordances, and every action is one large target.

## Motion

Motion appears only when something changed: a toast arriving, a panel opening, a row updating after a save. Durations are 150ms for small changes and 200ms for panels, with an exponential ease-out (`cubic-bezier(0.16, 1, 0.3, 1)`). Nothing animates on page load. With `prefers-reduced-motion: reduce`, everything changes instantly.

## Browser details

- **Focus:** a 2px `--accent` outline with a 2px offset, on `:focus-visible` only, the same for every control. It's at least 3:1 against every background above.
- **Selection** uses `--accent-soft` behind `--fg`, and the caret is `--accent`. `color-scheme` follows the theme, so native scrollbars and form controls match.
- **Links** are `--accent` with an underline at 2px offset. Underlines are only left out in navigation and table row actions, where position makes the link obvious.

## Components

Every interactive component has default, hover, focus, active, disabled and loading states, and fields also have an error state. The style-guide page shows each one in both themes.

| Component | Notes |
|---|---|
| Button | Primary (accent), secondary (outlined), ghost (toolbar), danger. One primary per view. A loading state keeps the width and shows a spinner in place of the icon |
| Text field, number field, select, combobox, checkbox, radio, switch | The label is above the field. A hint and an error sit below it, linked with `aria-describedby`. Number fields use tabular figures and no spin buttons |
| Password field | Has a show/hide toggle |
| Quantity stepper | For cart and pick lines: −, the field, +. Typing is always allowed. The limits come from the API's rules |
| Search field | Debounced at 250ms. It searches the server, as `?search=` does |
| Table | Sortable only where the API sorts. Selection uses checkboxes. Skeleton rows while loading |
| Badge | Status tones as above |
| Banner | Info, warning, error or success, inline at the top of the region it concerns |
| Toast | Polite live region, bottom right, gone after 5s; errors stay until dismissed |
| Dialog | Only for a confirmation that needs protected focus, or a short form that blocks the next step. Built on the native `<dialog>` element |
| Menu, popover, tooltip | Rendered in a portal, so a scrolling parent can't clip them. Tooltips are never the only place information appears |
| Tabs, sidebar navigation, breadcrumbs | Breadcrumbs appear only where pages nest (order → pick list) |
| Empty state | One sentence on what belongs here, and the action that adds it when the role can |
| Skeleton | Matches the layout it stands in for. No centred spinners over content |
| Money | Renders the API's `formatted` value, with the amount as a `data-` value for tests |
| Code | Monospace codes (SKU, barcode, document number) with a copy button |

## UX states

Every screen handles all of these. The style-guide page has a sample of each.

| State | What the user sees |
|---|---|
| Loading | Skeletons in the shape of the content. Anything faster than 300ms shows nothing |
| Empty | What would be here, why it's empty, and the next action ("No orders yet. Create one from the catalog.") A filtered list that's empty offers to clear the filter |
| Error (5xx, network) | A banner with the problem's `detail` and a Retry button. What the user typed is kept |
| Validation (422) | Each message next to its field. A summary at the top links to each field, and focus moves to the summary |
| Forbidden (403) | "You don't have access to this." Plus the way back. Navigation never offers it in the first place |
| Not found (404) | One page for "missing" and "not yours", because the API answers both the same way ([RBAC.md](RBAC.md#model)) |
| Conflict (409) | Specific to the problem type. `stale-draft`: a banner, "Someone else changed this order", with Reload. `insufficient-stock`: each short line is marked, showing what is available, with a button to set it to that number. `invalid-transition`: the record reloads and its new status is explained |
| Confirm destructive | Cancel, reject, void and deactivate show the record and its consequence in the button label ("Cancel order SO-2026-000123"). When the API needs a reason, the dialog asks for it |
| Success | A toast for actions that stay on the page; a redirect plus a toast for actions that leave it |
| Offline | A banner while the browser is offline. Writes are disabled rather than queued |

**Copy:** sentence case, plain verbs, and the product's own words (order, pick list, transfer, available). A button names its action ("Submit order", not "OK"). An error says what happened and what to do next.

## Brand

- **Name and wordmark:** "Suki" set in the interface face at 700 weight, in `--fg`. It doesn't use the accent, which stays reserved for actions. *Suki* is the Filipino word for a regular customer, which is who the product serves.
- **Tagline:** "Ordering and stock for wholesale suppliers." **(decision)**
- **Favicon:** an SVG, a white lowercase "s" from the wordmark on a 4px-rounded `--accent` square. `theme-color` is `--canvas` for each theme.

## The style-guide page

- **What it is:** a route, `/style-guide`, built in 2A. It runs in local and demo, and is left out of production builds.
- **What it shows:** every colour token with its measured pairs, the type scale, spacing, each component in every state, every status badge, and a sample of each UX state. A switch flips between light and dark.
- **How it's tested:** it's the first page the Playwright axe gate runs, in both themes. Every later screen joins the same gate, light and dark, with WCAG 2.2 AA rules, plus a keyboard pass: everything reachable, the focus visible, and no focus traps.

## Implementation (2A)

Styling is **Tailwind CSS v4**, set up so that only Suki's tokens exist. **(decision)**

- **The tokens are the theme.** `web/src/styles/theme.css` imports Tailwind, then clears every default namespace that the design system owns: `--color-*`, `--text-*`, `--font-*`, `--radius-*`, `--shadow-*` and `--ease-*` all start from `initial`. It then registers only the tokens in this doc. So `bg-surface`, `text-fg-muted`, `border-border-strong` and `text-sm` exist, and `bg-blue-500` doesn't.
- **Spacing** keeps Tailwind's single `--spacing` base of `0.25rem`. The 4px grid above maps straight onto `p-1` … `p-16`.
- **Themes switch variables, not classes.** Each colour token is defined once on `:root` as `light-dark(light, dark)`. `color-scheme` follows the OS, and `data-theme="light"` or `"dark"` on `<html>` overrides it. `@theme inline` points each colour utility at its variable. Components therefore need no `dark:` variants, and the contrast table above is exactly what renders in each theme.
- **State variants come from React Aria.** React Aria exposes state as data attributes (`data-hovered`, `data-pressed`, `data-focus-visible`, `data-disabled`, `data-invalid`, `data-selected`). The official `tailwindcss-react-aria-components` plugin turns them into variants, such as `focus-visible:` and `invalid:`. Every state in [Components](#components) is written that way, and the focus ring is defined once.
- **Class lists live in the wrapper components.** `Button`, `Field`, `Table`, `Badge` and the rest are our own components over React Aria. Screens compose those and only add layout classes (flex, grid, gap, width). Variants such as primary, secondary, ghost and danger, and each badge tone, are declared once with a small variant helper, and class merging is configured for the custom token names.
- **Lint keeps it honest.** An ESLint rule (the plugin is chosen in 2A) fails on arbitrary values for colour, spacing, size, radius and font (for example `bg-[#123456]` or `p-[13px]`), and on classes Tailwind doesn't know. A class from the cleared default theme would otherwise just produce no CSS without any warning.
- **Fonts** are bundled from the `@fontsource-variable/atkinson-hyperlegible-next` package, so the build serves them from its own origin. They're registered as `--font-sans` and `--font-mono`. Nothing is loaded from a CDN, so the CSP stays strict.
- **The style-guide page renders from the same theme file,** so it can't drift from what the screens use. It measures every contrast pair from the computed colours of the theme on screen.
- **Tests:** unit tests compare `theme.css` with the colour table and the status table above, and check every contrast pair in both themes. `make web-check` fails if a production build contains the style guide.
