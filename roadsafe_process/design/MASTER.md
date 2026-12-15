# RoadSafe Melaka: Design System (Master)

Source of truth for every page. A page-specific file in `pages/` overrides this one.

## Brand
- Concept: a shield (protection, authority) with a road and an amber centre line.
- Colours come from the Melaka state flag: blue, yellow, red, white.
- Logo files: `logo.svg` (light bg), `logo-dark.svg` (navy bg / sidebar), `logo-mark.svg` (favicon, icon).
- Wordmark: "Road" in navy plus "Safe" in red on light backgrounds; white plus amber on navy.

## Colour tokens
| Token | Hex | Use | Contrast |
|---|---|---|---|
| `--color-primary` | `#13294B` | Sidebar, headings, primary buttons | 14.5:1 on white |
| `--color-accent` | `#F2B705` | One main CTA per screen, active nav item | 9.8:1 with `#111827` text |
| `--color-danger` | `#B3261E` | Reject, delete, critical risk | 6.5:1 on white |
| `--color-success` | `#15803D` | Verified, completed | 5.0:1 on white |
| `--color-info` | `#1D4ED8` | Links, focus ring, under investigation | 6.7:1 on white |
| `--color-bg` | `#F4F6F9` | Page background | |
| `--color-surface` | `#FFFFFF` | Cards, tables | |
| `--color-text` | `#0F172A` | Body text | |
| `--color-text-muted` | `#5B6778` | Secondary text | 5.3:1 on bg |
| `--color-border` | `#E2E7EE` | Card and table borders | |

Amber is never used as text on white. Use `#8A5A00` for amber-toned text, as in the Pending badge.

## Status mapping (follows the DFD)
| State | Badge |
|---|---|
| Report submitted / Pending | amber tint |
| Verified | green tint |
| Case open / Under investigation | blue tint |
| Closed | grey tint |
| Rejected | red tint |

Hazard severity and AI risk: Low (green), Medium (amber), High (orange `#C2410C`), Critical (solid red). Always show the text label as well as the colour.

## Typography
- Headings and KPI numbers: Lexend 600/700.
- Body: Source Sans 3 400/600, 16px, line-height 1.55.
- Numbers in tables and KPIs: `font-variant-numeric: tabular-nums`.

## Layout
- Public site: top navbar, hero, report-an-accident CTA, and a login/register modal (the ECIFMS pattern).
- Portals (Traffic Police, Road Inspector, IT Officer): 240px navy sidebar, top bar, KPI card row, then tables/panels.
- Spacing on a 4/8px scale. Radius 6 / 10 / 14px. One subtle card shadow.
- Breakpoints: 375 / 768 / 1024 / 1440. Below 900px the sidebar collapses.

## Components
- Buttons are at least 44px tall. Variants: accent (main CTA), primary, outline, danger.
- Inputs have visible labels and help text below. Errors appear under the field.
- Icons: Lucide, 18px in nav and buttons. No emoji.
- Focus: 3px `#1D4ED8` outline on every interactive element.

## Avoid
- More than one amber CTA per screen.
- Showing status by colour alone.
- Pure-white page background (use `--color-bg`).
