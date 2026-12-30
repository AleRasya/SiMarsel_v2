# SiMarsel V2 design rules

Read this document before changing anything a user can see: Blade views, CSS, UI JavaScript, interface copy, charts, tables, forms, toasts, and dialogs. These are rules, not suggestions. If a ticket or an approved design conflicts with this document, name the conflict in the PR and ask the reviewer. Do not quietly pick one side.

Every token below comes from `resources/css/app.css` as of 28 December 2026. When a token in `app.css` changes, update this document in the same PR.

Each rule is marked by where it stands today:

- No mark: the rule describes what the code already does.
- **(to add)**: the rule needs a token or change that is not in the code yet. The first PR that touches the affected area adds it.

## 1. Direction

SiMarsel is Cerebrum's internal work tool. Managers, supervisors, and staff open it every day to read sales numbers, manage promo codes, fill the content worksheet, and move tasks. They come to make decisions, not to look at decoration.

Design read: internal data app for Marketing Sales managers and staff, calm and information-dense, dial ENERGY 1 / RHYTHM 2 / MOTION 1.

| Dial | Value | What it means in SiMarsel |
|---|---|---|
| ENERGY | 1 | Calm. Numbers, tables, and status stand out, not backgrounds or ornaments. |
| RHYTHM | 2 | Consistent across pages, varied only where the content differs (a KPI dashboard does not have to look like the worksheet). |
| MOTION | 1 | Feedback only: press, open a panel, open a dropdown. No page entrance animation and no looping motion. |

SiMarsel's identity comes from three things repeated on every page:

1. Steel blue `primary` `#3d5a80` as the only action color.
2. Table headers in the logo blue (`sidebar-accent`) with `sidebar-accent-text` text, so the text follows the theme (white in light, dark `#151b22` on the lighter blue in dark).
3. Metadata written as one line of plain text separated by ` · `, never as a row of colored labels.

The final test: swap the logo and the product name, and the page should still read as SiMarsel because of these three things, not because of a template.

Reference screens named in `PRODUCT.md`: Ringkasan Performa (`/dashboard`), Kelola Kode (`/promo`, promo code panel), and Input Massal (promo code bulk modal). When a rule here is unclear, look at how these screens solve it, and fix the screen if it breaks a rule.

## 2. Hard bans

These apply to all new UI code and to every line touched in an existing file. Breaking one means the PR is not ready.

1. **No pills.** No capsule-shaped element (`rounded-full`) that contains text: not a button, label, status, category, brand, role, or tab. The only exceptions are in section 5.3.
2. **No colored labels for metadata.** Category, brand, platform, division, role, content type, and module are plain `muted` text on one meta line, separated by ` · `. Example: `Tasklist · SEO - Artikel · JadiASN`. When two values repeat each other (`SEO` and `SEO - Artikel`), write only the more specific one.
3. **No badge above a heading.** No small label above an `h1` or a card title that repeats what the title says.
4. **No decorative status dots.** A colored dot may only mark a real state (for example, unread). No glow, no looping pulse.
5. **No colored left-edge stripe** on cards, rows, or headings as decoration.
6. **No gradients, glow, glassmorphism, grid patterns, or blobs** as backgrounds. The one allowed gradient is the loading shimmer sheen (section 9). The login page is a documented exception (section 11).
7. **No emoji** in interface copy, headings, buttons, or toasts.
8. **No em dash** (character U+2014) in interface copy, documents, code comments, commit messages, or PRs. Use a comma, period, colon, or parentheses.
9. **No invented numbers, names, or data.** Mockups, display fixtures, and documentation examples use data that is clearly an example (`[REAL DATA]`, `Nama Anda`) or data a seeder really creates. A statistic without a source is not shown.
10. **No dead controls.** A button, link, or menu item with no working behavior is not shown. The sidebar never links to a page that does not exist.
11. **No raw hex colors in new code** (`text-[#3D5A80]`, `darkMode ? '#..' : '#..'`). Use the tokens in section 3. If the needed token does not exist, add it to `app.css` for both themes.
12. **No `outline: none` without a visible replacement** focus style.
13. **No patching CSS or Blade with a script** (`str.replace` over source files). Change the source directly.

## 3. Color

### 3.1 Core palette

Three color roles only: neutrals for surfaces and text, `primary` for actions, and status colors for states. There is no fourth accent color.

| Tailwind token | Light | Dark | Used for |
|---|---|---|---|
| `canvas` | `#ffffff` | `#0f141a` | Page background |
| `surface` | `#f0f4f8` | `#18212b` | Cards, panels, dialogs, drawers, popovers |
| `soft` | `#d9e3ee` | `#0e141b` | Boxes inside a card, row hover, highlighted dropdown option |
| `field` | `#f8fafc` | `#0c1117` | Input fill. Inside the light `.ck-form` it becomes `#ffffff` |
| `line` | `#aebdd0` | `#4d627b` | Dividers and card borders |
| `field-line` | `#b8c4d4` | `#41556e` | Input borders (fails 3:1, see 3.4) |
| `ink` | `#1e293b` | `#e8edf2` | Main text, KPI numbers |
| `label` | `#55616f` | `#94a3b8` | Field labels, small column titles, secondary text on `soft` |
| `muted` | `#5f6b7a` | `#9aa6b2` | Meta lines, timestamps, help text |
| `primary` | `#3d5a80` | `#4a6f9f` | Primary buttons, links, selected items, focus |
| `primary-hover` | `#2f4766` | `#3d5f8c` | Hover and pressed state of primary buttons |
| `primary-soft` | `#e8eef5` | `#1e2a38` | Background of a selected list item or active option |
| `navy` | `#0f2340` | `#5b8bd0` | Hover of buttons that already use `primary-hover`, chart accent |

The sidebar has its own tokens: `sidebar` (`#f0f4f8` / `#18212b`), `sidebar-line`, `sidebar-text`, `sidebar-muted`, `sidebar-accent` (`#3d5a80` / `#8fb0d6`), `sidebar-accent-text` (`#ffffff` / `#151b22`), and `sidebar-soft`. Table headers reuse them.

KPI tiles in Creative Desk and Manajemen Konten use `tile`, `tile-line`, `tile-label`, and `tile-sub`.

`text-primary` turns into `#8fb0d6` in the dark theme through a rule in `app.css`. Do not restate the color.

### 3.2 Status colors

A status is always colored text, plus an icon for `danger` and `warning`. Status colors are not used as full backgrounds, except for a message box that holds the message itself, such as the page error banner `rounded-lg border border-red-200 bg-red-50 px-4 py-2.5 text-sm text-red-700` with `role="alert"`.

| Role | Class | Light | Dark | Used for |
|---|---|---|---|---|
| danger | `text-red-700` | `#b91c1c` | `#fca5a5` | Validation errors, failed sync, overdue |
| warning | `text-amber-700` | `#b45309` | `#fcd34d` | Deadline reminders, Markaz token about to expire |
| info | `text-sky-700` | `#0369a1` | `#7dd3fc` | Neutral notices the user should read |
| success | `text-emerald-700` | `#047857` | `#6ee7b7` | Saved, succeeded, posted |
| urgent (Creative Desk) | `text-urgent` | `#cf0f47` | `#ff6b8e` | Urgent priority in the worksheet and queue |

The dark values are already mapped in `app.css`, so the class alone is enough.

`--color-urgent` is defined for both themes in `app.css`; `create-konten` and `creativedesk` use `text-urgent`, `bg-urgent`, and `border-urgent` instead of raw hex.

### 3.3 Measured contrast

Measured with the WCAG 2.x relative luminance formula (any WCAG checker gives the same ratios, for example the WebAIM Contrast Checker). Normal text needs 4.5:1. Large text needs 3:1: at least 24px regular, or about 18.67px (14pt) bold. Regular text at 18px still needs 4.5:1. See [WCAG 2.2, 1.4.3 Contrast (Minimum)](https://www.w3.org/WAI/WCAG22/Understanding/contrast-minimum.html). Visual cues needed to identify controls, their states, or meaningful parts of graphics need at least 3:1 against adjacent colors. See [WCAG 2.2, 1.4.11 Non-text Contrast](https://www.w3.org/WAI/WCAG22/Understanding/non-text-contrast.html).

| Pair | Ratio | Result |
|---|---|---|
| `ink` on `canvas` / `surface` / `soft` | 14.63 / 13.24 / 11.27 | Pass |
| `muted` on `canvas` / `surface` | 5.43 / 4.91 | Pass |
| `muted` on `soft` | 4.18 | **Fail.** On `soft`, use `label` (4.86) |
| `label` on `surface` | 5.71 | Pass |
| `primary` on `canvas` / `surface` / `primary-soft` | 7.06 / 6.39 / 6.05 | Pass |
| white on `primary` / `primary-hover` | 7.06 / 9.48 | Pass |
| light status on `surface` (danger, warning, info, success) | 5.85 / 4.54 / 5.37 / 4.96 | Pass. `warning` is close to the limit: never put it on `soft` |
| urgent `#cf0f47` on `surface` / `canvas` | 4.98 / 5.51 | Pass |
| dark: urgent `#ff6b8e` on `surface` / `canvas` | 6.00 / 6.82 | Pass |
| light: urgent on a 10% urgent tint over `surface` | 4.22 | **Fail.** Put urgent text on `canvas`, not on a tint |
| `primary` on `primary-soft` (selected "Filter lainnya") / dark: `#8fb0d6` on `primary-soft` | 6.05 / 6.48 | Pass |
| dark: `ink` / `muted` / `label` on `surface` | 13.81 / 6.56 / 6.34 | Pass |
| dark: `#8fb0d6` on `surface` | 7.24 | Pass |
| dark: white on `primary` | 5.17 | Pass |
| dark: status on `surface` | 8.57 / 11.28 / 9.75 / 10.67 | Pass |
| light: `sidebar-muted` on `sidebar` | 5.64 | Pass |
| dark: `sidebar-accent-text` on `sidebar-accent` | 7.72 | Pass |

Any new pair must be measured first and added to this table in the same PR. Never conclude that a pair passes by eye.

### 3.4 Component boundaries that fail

Card and input borders do not reach 3:1:

| Pair | Ratio |
|---|---|
| `line` on `canvas` | 1.91 |
| `field-line` on `field` | 1.69 |
| `.ck-form` border `#8a9bb5` on white | 2.82 |
| dark: `line` on `surface` | 2.59 |
| dark: input border `#3f5269` on `soft` | 2.31 |

Rules:

- Dividers and card borders may stay `line`, because they are not the only thing that identifies the component.
- Input, checkbox, and secondary button borders must reach 3:1. **(to add)** `--color-control-line`: light `#73849c` (3.81 on white, 3.45 on `surface`), dark `#62768f` (3.49 on `surface`, 3.97 on `soft`). The first PR that touches a form adds the token, and the inputs it touches move to it.
- A focused input switches its border to `primary` and gets `ring-2 ring-primary/20`, as `x-dropdown` does today.

### 3.5 Chart colors

Chart.js charts currently use `#3b5b8c` (main series), `#059669` (second series or growth), `#f59e0b` (third series or warning), `#94a3b8` (comparison or previous period), and grid lines `#e3e6ea`.

- At most four series per chart. Beyond that, split the chart or use a table.
- The comparison period is drawn in `#94a3b8` with `borderDash: [6, 4]`, as in `performance/combined-trend.js` and `promo/chart.js`, so it reads without the legend.
- The chart title states its question, for example "Revenue promo per hari, 30 hari terakhir", not "Overview".
- Legends use `trend-series-swatch`: a solid line, a dashed line, or a `rounded-sm` bar, matching how the series is drawn.
- The dark theme currently inverts every canvas with `filter: invert(0.9) hue-rotate(180deg)`. That is a shortcut. A new chart may keep it, but if its colors look wrong in the dark theme, give it real dark colors and remove the filter for that chart.

## 4. Typography

One typeface: **Instrument Sans** (`--font-sans`). It is already loaded, its numerals stay readable in dense tables, and it is not the Inter default most generated apps use. Do not add a second typeface. Monospace is only for promo codes, technical IDs, and tokens, through the system `font-mono`.

| Role | Classes | Size | Weight |
|---|---|---|---|
| Page title `h1` | `text-2xl font-bold tracking-tight text-ink` | 24px | 700 |
| Page title on mobile | `text-xl sm:text-2xl` | 20px | 600 to 700 |
| Card title `h2` | `text-sm font-semibold text-ink` | 14px | 600 |
| KPI number | `text-2xl font-bold tabular-nums` (or `.performance-value`) | 24px | 700 |
| Body, table cells, inputs | `text-sm` | 14px | 400 |
| Field labels, small buttons | `text-xs font-semibold` or `text-sm font-medium` | 12 to 14px | 500 to 600 |
| Meta lines, timestamps | `text-xs text-muted` | 12px | 400 |
| Smallest text | `text-[11px]` | 11px | 400 to 600 |

Rules:

- Nothing below 11px. The remaining `text-[10px]` and `text-[9px]` are debt (section 12).
- Every number compared across rows (tables, KPIs, percentages) uses `tabular-nums`.
- No all-caps labels with wide tracking (`HOW IT WORKS`). Headings and labels use sentence case. Abbreviations stay uppercase (KPI, AOV, QC, PIC).
- Hierarchy comes from size and weight, not from new colors.

## 5. Shape

### 5.1 Radius

| Token | Value | Used for |
|---|---|---|
| `rounded-panel` | 14px | Cards, panels, dialogs, desktop drawers |
| `rounded-xl` | 12px | Popovers, dropdown lists, toasts |
| `rounded-lg` | 8px | Buttons, inputs, selects, boxes inside a card, segmented control container |
| `rounded-md` | 6px | Segmented control items, number counters, options inside a list |
| `rounded-sm` | 4px | Chart legend swatches, checkboxes |

Radius marks the level. An element inside a card never has a larger radius than the card.

### 5.2 Shadows

- Cards and panels that sit on the page use at most `shadow-sm` (the existing card style on `/dashboard`). Nothing larger.
- Floating layers get a real shadow:
  - Dropdown lists and popovers: `box-shadow: 0 12px 32px rgb(23 33 43 / 0.14)` (already used by `::picker(select)`, `.ck-select-list`, and `x-dropdown`).
  - Dialogs and drawers: `shadow-lg`.
  - Toasts: the shadow in `toast.css`.
- `shadow-xl` and `shadow-2xl` are not used in new code.

### 5.3 When `rounded-full` is allowed

Only for shapes that are actually round and carry no text label:

- An avatar or initials circle.
- A toggle switch track and knob.
- A progress bar (`h-1.5`).
- A 6 to 8px status dot that marks a real state.
- The unread counter on the bell (digits only, capped at `99+`).

Everything else uses a radius from 5.1.

### 5.4 Layers (z-index)

| Layer | Value | Examples |
|---|---|---|
| Sticky table cells and headers | `z-10` | Sticky first column, sticky `thead` |
| Sticky page chrome | `z-20`, `z-30` | Compact dashboard header (`z-20`), mobile top bar (`z-30`) |
| Dropdowns and popovers | `z-40` | `x-dropdown`, filter menus |
| Dialogs, drawers, mobile sidebar, toasts | `z-50` | `createDialogManager` dialogs, `toast.css` |
| A confirmation dialog opened from another dialog | `z-60` | Promo code confirm, discard changes |

Do not invent a value outside this scale. If a new layer is needed, add it to this table.

## 6. Components

### 6.1 Buttons

| Variant | Core classes | When |
|---|---|---|
| Primary | `inline-flex h-11 items-center justify-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-white hover:bg-primary-hover` | One per working area: save, create, send |
| Secondary | `h-11 rounded-lg border border-line bg-white px-4 text-sm font-semibold text-ink hover:bg-soft` | Cancel, export, supporting actions |
| Text | `text-sm font-semibold text-primary hover:underline` | Light actions inside a card ("Tandai semua dibaca") |
| Danger | `bg-red-600 text-white hover:bg-red-700` (current pattern) or text `text-red-700` | Delete, release a PIC. Always behind a confirmation dialog |

- 44px tall (`h-11`) on mobile. From `sm` up, dense toolbars may use `sm:h-9`.
- Every button has `focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary`.
- Disabled buttons use the `disabled` attribute with `disabled:cursor-not-allowed disabled:opacity-50`.
- The solid danger button is not safe in the dark theme: `bg-red-600` maps to `#f87171`, and white text on it is only 2.77:1. In the light theme, white on `#dc2626` is 4.83:1 and on `#b91c1c` 6.47:1. **(to add)** `--color-danger-solid`: `#b91c1c` in both themes (white on it 6.47:1). The first PR that touches a danger button adds and uses it.
- Icon-only buttons need `aria-label`. The icon is `aria-hidden="true"`, which `x-icon` already sets.
- No decorative arrows (`→`) on buttons.
- Button labels name the action: "Simpan konten", "Tambah baris", "Lihat tugas". Not "Submit", "Klik di sini", or "Mulai".

### 6.2 Inputs and forms

- Every field has a visible `<label>`. A placeholder is not a label.
- An input is as tall as the buttons in the same row (`h-11`, or `sm:h-9` in toolbars).
- An error is `text-red-700` text under the field that says what is wrong and how to fix it. A red border alone is not enough.
- Server error messages are shown as-is when they are already clear Indonesian. Otherwise map them in the page's `describe...Error` helper.
- Choices use a plain `<select>` (styled through `appearance: base-select`, with the `select.js` fallback) or `x-dropdown`. Do not build another dropdown.

### 6.3 Tables

- Header: `bg-sidebar-accent text-sidebar-accent-text`, applied automatically to `thead th` by `app.css`.
- Body: `#fbfdff` in light and `#222d3b` in dark, also automatic.
- Columns come from the decision the user makes in that table. The deciding column goes on the left.
- Numbers are right-aligned with `tabular-nums`. Text is left-aligned.
- On mobile, a wide table sits in an `overflow-x-auto` wrapper with a `sticky` first column. The page itself never scrolls sideways.
- A status in a cell is status-colored text (3.2), never a capsule.

### 6.4 Cards and panels

- Card: `rounded-panel border border-line bg-surface p-5`, optionally `shadow-sm` (5.2).
- Boxes inside a card use `rounded-lg` and get the `soft` background automatically.
- KPI cards do not have to be equal. A page's main KPIs (Revenue Promo and Transaksi Promo on `/promo`) may be larger than the supporting ones.
- Do not build a row of identical cards just to fill the row.

### 6.5 Segmented controls and tabs

- Container: `inline-flex rounded-lg border border-line p-1`.
- Item: `rounded-md px-3 text-xs font-semibold`, 44px tall on mobile (`h-11 sm:h-9`).
- Selected item: `bg-primary text-white` with `aria-pressed="true"`, or `role="tab"` with `aria-selected`.
- When items do not fit on mobile, the container scrolls (`overflow-x-auto`). Do not shrink the text below 12px.

### 6.6 Labels and counters

Only two filled labels are allowed:

- **Number counter**: `rounded-md bg-primary-soft px-2 py-0.5 text-xs font-semibold tabular-nums text-primary-hover`, containing digits only (tab counts, unread counts).
- **Self marker**: "Anda" in the account table may use the same shape, because it marks a real state (the row of the signed-in user).

Role in the sidebar and header, category, brand, platform, content type, and status are plain text. Right and wrong:

| Right | Wrong |
|---|---|
| `Tasklist · SEO - Artikel · JadiASN` as one `text-xs text-muted` line | Three colored capsules `Tasklist`, `SEO`, `JadiASN` |
| `Pengingat` in `text-amber-700` on the meta line | A yellow capsule reading `PENGINGAT` |
| `Gagal sinkron` in `text-red-700` with the `alert` icon | A pulsing red dot next to the title |

### 6.7 Icons

- Only through `<x-icon name="..." />` (`resources/views/components/icon.blade.php`). A new icon is added as a path in that component, in the same style: 1.7 stroke, round caps and joins, 24 grid.
- Default size `size-4`. Large buttons may use `size-5`. Status icons in lists stay `size-4`.
- An icon must relate to its content (`calendar` for deadlines, `alert` for failures). If nothing fits, use no icon.
- No sparkle, star, lightning, or robot icons as feature decoration. The `bot` path in `x-icon` is currently unused. Do not use it as decoration.

### 6.8 Dialogs, drawers, toasts

- Dialog: `rounded-panel border border-line bg-surface p-5 shadow-lg`, opened through `createDialogManager` (`resources/js/components/dialog.js`). Escape closes it, and focus returns to the trigger.
- Drawer: right-side panel on desktop, bottom sheet of at most 88% of the screen height on mobile. The reference is the notification drawer in PR #246.
- Toast: through `showToast()` (`resources/js/components/toast.js`). One toast reports one event. Error toasts use `role="alert"`. Do not use a toast for form validation errors, because those belong next to the field.

### 6.9 Sidebar and navigation

- Active item: `bg-sidebar-accent text-sidebar-accent-text` with `aria-current="page"`.
- Submenus open and close through a button with `aria-expanded`.
- On mobile, the sidebar opens from a labelled button in the header. Escape closes it, and focus returns to the button.
- Every item leads to an existing page the user's role may open. Items the role may not open are hidden, and the server still rejects the request.

### 6.10 Page header

The pattern used by `/dashboard`:

- `<header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">`.
- Left: the `h1`, then one `text-sm text-muted` line describing the page, with extra facts appended after ` · ` (for example "Diperbarui 14.05").
- Right: the page's actions, with the primary one last.
- Use the shared state notice pattern for loading outcomes across modules. Place each notice near the area it affects. For example, the Dashboard puts its combined data-load notice after the filter and before the affected results. Give session expiry a visible "Login" action and use "Coba Lagi" for failures that can be retried.

## 7. Layout and responsive behavior

- Breakpoints are Tailwind's defaults: `sm` 640px, `lg` 1024px, `xl` 1280px. `max-[359px]` is only for very narrow screen fixes.
- Three states must be checked: under 640px (one column), 640 to 1023px (two columns where the content fits), and 1024px and up (full layout with the sidebar).
- No horizontal page scroll at 360px wide. Wide tables and charts may scroll inside their own wrapper.
- Touch targets are at least 44 x 44px on mobile, with space between them.
- Spacing follows Tailwind's 4px scale. Sections on a page `space-y-6`, inside a card `space-y-4`, between fields `gap-3` or `gap-4`. On mobile, card padding may drop to `p-4`.
- Each screen has one focal point: the number or list that decides the user's next move. Everything else defers to it.
- Full-height layouts use `dvh`, not `vh`.

## 8. Dark theme

- The theme is set by `data-ck-theme="dark"` on `<html>`. Both themes must work after every change.
- New code uses tokens only, so the dark theme follows automatically. Do not add more `darkMode ? '...' : '...'` ternaries with hex values.
- Every UI PR includes light and dark screenshots of the changed area.

## 9. Motion

| Motion | Value | Source |
|---|---|---|
| Panel or content appears | `ck-appear` 200ms, `cubic-bezier(0.16, 1, 0.3, 1)`, 6px rise | `app.css` |
| Button press | `scale: 0.98`, 150ms | `app.css` |
| Dropdown list | 150ms open, 100ms close | `app.css`, `x-dropdown` |
| New table row | `ck-row-enter` 240ms | `app.css` |
| Loading shimmer | `animate-shimmer` 1.4s with a white sheen gradient, hidden under `motion-reduce` | `loading-shimmer.blade.php` |

- Any motion beyond feedback sits inside `prefers-reduced-motion: no-preference`.
- Looping motion is only allowed while data is loading (spinner, shimmer), and it stops when the data arrives. No `animate-pulse` or `animate-bounce` to attract attention.
- No page entrance animation, parallax, or scroll-driven motion.

## 10. Interface copy

- Interface text is Indonesian. This document is in English, but every string shown to users is Indonesian. Business terms the team already uses stay as they are (Revenue, AOV, QC, PIC, Worksheet, Board).
- Sentence case for headings, labels, and buttons. Established feature names keep their capitals (Manajemen Konten, Creative Desk, Tasklist). One exception: the retry button is always "Coba Lagi" (capital L), the form #243 uses across the app. Running text keeps "coba lagi" in lowercase ("Gagal menyimpan. Coba lagi.").
- Say what happened: "Konten tersimpan.", "Token Markaz berlaku sampai 30 Des 2026". No "Yuk", "Wah", stacked exclamation marks, or marketing promises.
- Numbers use `id-ID` (`Intl.NumberFormat('id-ID')`): `Rp1.250.000`, `12,5%`. Dates `28 Des 2026`, times `14.05 WIB`. The time zone is always WIB.
- Empty, loading, and error states each have their own text:

| State | Must contain | Example from the app |
|---|---|---|
| Empty | A neutral message that identifies the empty result and, when helpful, an action that fills it | "Belum ada divisi", "Belum ada platform" |
| Loading | A skeleton or spinner with text naming what loads | "Mengambil data…", "Mengambil periode…" |
| Retryable error | What failed and a retry action scoped to the failed requests | "Daftar divisi belum bisa ditampilkan." + "Coba Lagi" button |
| Session expired | A single notice with a Login action | "Sesi berakhir. Silakan login kembali." + "Login" button |
| Forbidden | An explanation without technical detail | "Anda tidak memiliki akses untuk tindakan ini." |
| Deleted | A short explanation | "Tugas tidak ditemukan atau sudah dihapus." |

- Technical messages (SQLSTATE, table names, stack traces, internal URLs) are never shown to users.

Word choices, aligned with the UX Writing pass in #243:

| Do not use | Use |
|---|---|
| Ekspor, Mengekspor… | Export, Menyiapkan file… |
| Unduh, diunduh | Download, di-download |
| Unggah, diunggah | Upload, di-upload |
| Tautan | Link |
| Memuat… / Dimuat | Mengambil data… / Diperbarui |
| Gagal memuat X. | X belum bisa ditampilkan. |
| Muat ulang (button) / Muat ulang halaman | Coba Lagi / Refresh halaman |
| Silakan coba lagi | Coba lagi |
| dapat (tidak/belum/hanya) | bisa |
| Ubah (button and action title) | Edit |
| pengguna (meaning an account) | akun |
| Silakan login kembali. | Silakan login kembali. (unchanged) |

Intentional exceptions #243 leaves as they are: the "Anda" form of address, "Login"/"Logout", the metric name "Pengguna Baru", the word "penggunaan", and "Ubah filter" on Promo.

## 11. Reference screens

These rules come from `PRODUCT.md` and apply on top of everything above.

**Ringkasan Performa (`/dashboard`)**

- The global filter (period and platform) sits above every section, and every section follows it. The loaded period is visible in the header meta line.
- Comparison values always name the period they compare against.
- Formulas and aggregation live in the backend. The UI never recomputes a KPI.

**Kelola Kode and promo analysis (`/promo`)**

- Revenue Promo and Transaksi Promo are the two main KPIs and get the most weight on the screen. Other metrics are supporting context.
- The filter toolbar is compact, with details that expand on demand.
- The trend is one combined chart with clear units and legend, not one chart per metric.

**Input Massal (promo code bulk modal)**

- The main flow is typing rows by hand. Tab moves between fields in visual order, adding a row keeps focus in the new row, and each row shows its own validation result.
- Pasting from Excel or Sheets stays available as a secondary path.
- After saving, each row shows its own result (`created`, or `failed` with the reason).

**Login (`resources/css/pages/auth.css`)**

The login page is a documented exception. It is always light, uses its own `--auth-*` tokens, has a hero panel with gradients and a yellow accent `#ffd073`, and uses `Segoe UI` instead of Instrument Sans. Do not copy any of these into the app. The typeface mismatch is debt (section 12).

## 12. Known design debt

The code below breaks this document. Do not copy it. A PR that touches one of these files fixes the part it touches.

| Location | Problem | Fix |
|---|---|---|
| `pages/creativedesk/components/target-header.blade.php` | `rounded-full` segmented control | Container `rounded-lg`, items `rounded-md` (6.5) |
| `pages/performance/components/performance-transactions.blade.php` | Status as a `rounded-full ring-1` capsule | Status-colored text (3.2) |
| `pages/performance/components/sales-summary-card.blade.php`, `performance-payment-method.blade.php`, `performance-product-type.blade.php` | Notes as yellow `rounded-full border-amber-300` capsules | `text-amber-700` text with the `alert` icon |
| `components/sidebar.blade.php`, `layouts/dashboard.blade.php` | Role as a filled label | `text-xs text-sidebar-muted` text |
| `pages/promo/...`, `pages/settings/...` (`rounded-md bg-primary-soft px-2 py-0.5`) | Filled labels for values that are not numbers | Plain text, except number counters and "Anda" (6.6) |
| `pages/create-konten/...`, `pages/creativedesk/...` | Raw hex and `darkMode` ternaries | Tokens (section 3) |
| Every file with `text-[10px]` or `text-[9px]` | Text below 11px | At least `text-[11px]` |
| Input borders in every form | 1.69 to 2.82:1 | `--color-control-line` (3.4) |
| Solid danger buttons `bg-red-600 text-white` | 2.77:1 in the dark theme | `--color-danger-solid` (6.1) |
| `resources/css/pages/auth.css` | `Segoe UI` instead of Instrument Sans | Confirm with the team, then align |
| Elements using `shadow-xl` or `shadow-2xl` | Shadow larger than the scale | `shadow-lg` for floating layers, `shadow-sm` at most for cards |
| Menus in `creativedesk/components/filter-bar.blade.php` (`z-20`) and `performance/components/performance-filter.blade.php` (`z-30`) | Dropdown below the `z-40` layer | `z-40` (5.4) |

When you find another violation, add a row here.

## 13. UI PR checklist

Copy this list into the PR description. Answer each item with evidence, not an empty tick.

- [ ] No pills, colored metadata labels, badges above headings, decorative dots, left-edge stripes, gradients, emoji, or em dashes (section 2).
- [ ] Colors come from tokens only. Any new color pair is measured and added to 3.3.
- [ ] Smallest text is 11px, numbers use `tabular-nums`.
- [ ] Checked at 360px, 768px, and 1280px wide. No horizontal page scroll.
- [ ] Checked in the light and dark themes, screenshots attached.
- [ ] Works with the keyboard alone: logical Tab order, Enter and Space activate, Escape closes dialogs, focus is visible.
- [ ] Empty, loading, and error states exist and their text follows section 10.
- [ ] No dead controls and no invented data.
- [ ] `npm run build` and `npm run test:frontend` pass.
- [ ] If the PR touches a file listed in section 12, the touched part is fixed and the row is updated.
