---
name: human-enterprise-ui
description: >-
  Audits and refactors Smart-School dashboard React/Inertia/Tailwind interfaces to replace
  generic AI-looking styling (excessive border-radius, rounded-2xl/3xl cards, pill-everything,
  bubbly shadows, decorative blobs, gratuitous gradients) with crisp, restrained, human-crafted
  enterprise ERP design tokens. Use when reviewing UI quality, styling new pages, or reducing
  border-radius and visual noise in resources/js or resources/css.
---

# Human-Crafted Enterprise UI Skill

Use this skill whenever you design, review, or refactor dashboard screens in `Smart-School` (`resources/js/**`, `resources/css/app.css`).

## Core Principle
Real-world enterprise dashboards (Stripe, Linear, GitHub Enterprise, mature Arabic ERP systems) rely on **restraint**: crisp 4px–8px corners, 1px hairline borders, neutral surfaces, tabular numbers, and purposeful color accents. Over-rounded cards (`rounded-2xl`, `rounded-3xl`), pill buttons/badges everywhere, glowing colored shadows, and corner gradient blobs instantly scream "AI-generated template."

## Strict Radius & Surface Mapping

| UI Element | Avoid (AI Template) | Replace With (Human ERP) |
| :--- | :--- | :--- |
| Cards, panels, tables, stat cards | `rounded-2xl`, `rounded-3xl`, `shadow-xl` | `rounded-lg` (`8px`), `border border-slate-200 dark:border-slate-700/80`, `shadow-sm` |
| Modals, dialogs, login card | `rounded-3xl`, `rounded-2xl`, `shadow-2xl` | `rounded-[10px]` or `rounded-lg`, `border`, subtle `shadow-lg` |
| Buttons, inputs, selects, icon buttons | `rounded-xl`, `rounded-2xl`, `rounded-full` | `rounded-md` (`6px`) or `rounded` (`4px`) |
| Sidebar nav items, header tabs, dropdowns | `rounded-xl`, `rounded-2xl`, `rounded-full` | `rounded-md` (`6px`) |
| Status badges, filter tags, chips | `rounded-full` | `rounded` (`4px`) with subtle border or soft tint |
| Table headers | Gradient backgrounds | Flat `#f8fafc` (light) / subtle slate tint (dark) |
| Stat cards | Corner blurred circle blobs, lift-jump hover | Clean 3px accent strip (or plain border) + flat hover border shift |
| Avatars, status dots (`w-2 h-2`), tiny count indicators | — | Keep `rounded-full` (valid circular geometry) |

## Audit & Refactor Procedure

1. **Measure current radius drift** in the target directory:
   - Search for `\brounded-3xl\b`, `\brounded-2xl\b`, `\brounded-xl\b`, and unnecessary `\brounded-full\b`.
2. **Use shared CSS tokens first** (`resources/css/app.css`):
   - `--radius-sm: 4px`, `--radius-md: 6px`, `--radius-lg: 8px`, `--radius-xl: 10px`.
   - Reuse `.erp-card`, `.stat-card`, `.erp-btn`, `.erp-input`, `.erp-select`, `.erp-table-wrapper`, `.erp-badge`, `.erp-modal`.
3. **Strip AI noise on edited components**:
   - Remove unnecessary glossy pseudo-elements, neon colored shadows (`shadow-emerald-500/30`), and bouncing hover transforms (`hover:-translate-y-1`).
   - Prefer crisp borders and color transitions (`transition-colors duration-150`).
   - Keep numeric KPIs aligned with `tabular-nums`.
   - Respect RTL layout and `Tajawal` font hierarchy.
4. **Verify**:
   - Run `npm.cmd run build` after CSS/JSX edits to confirm zero Vite/Tailwind build errors.
   - Visually verify both light and dark modes (borders remain visible, contrast stays strong).
