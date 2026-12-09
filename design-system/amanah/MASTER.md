# Design System Master File

> **LOGIC:** When building a specific page, first check `design-system/pages/[page-name].md`.
> If that file exists, its rules **override** this Master file.
> If not, strictly follow the rules below.

---

**Project:** Amanah
**Generated:** 2026-11-30 10:57:09
**Category:** Non-profit/Charity

---

## Wise look (design/wise, 2026-12-09) — overrides everything below

The user chose to restyle the whole app (public sites, dashboards, admin, auth) after the Wise-inspired
`DESIGN.md` in the project root (from VoltAgent/awesome-design-md, MIT). That file is the base; the table below
is how it maps onto Amanah's tokens in `resources/css/app.css` (`@theme`). Never raw hex in Blade.

| Token | Light | Dark | Why |
|-------|-------|------|-----|
| `primary` / `accent` | `#9FE870` lime | same | Wise green. **Fill only** (buttons, active pills, bars, tints) with `on-primary` ink text: 13.1:1 |
| `primary-hover` | `#CDFFAD` | same | Wise's lighter active green |
| `primary-ink` | `#163300` forest | `#9FE870` | Brand color as **text, icons, links, borders, rings, checkboxes**: lime text on white is 1.5:1. 13.9:1 on white |
| `primary-ink-hover` | `#0E0F0C` | `#CDFFAD` | Link hover |
| `background` / `canvas` | `#E8EBE6` sage | `#0E0F0C` | Page; white cards on sage = the elevation (flat, almost no shadow) |
| `foreground` | `#0E0F0C` ink | `#E8EBE6` | 16:1 |
| `muted-foreground` | `#454745` | `#A7AAA3` | 9.4:1 / 7.5:1 on the card. Wise's `#868685` mute fails for text |
| `input` | `#868685` | `#74786F` | Control borders ≥ 3:1 |
| `destructive` | `#D03238` | `#FF7A7F` | 5.0:1 / 7.0:1 |
| `success` on `success-bg` | `#054D28` on `#E2F6D5` | `#8EE6A3` on `#10291A` | |
| `warning` on `warning-bg` | `#8A5300` on `#FFF4C2` | `#FFD11A` on `#2B2408` | Wise's `#B86700` is 3.5:1 on white (fails) |
| `ring` | `#163300` | `#9FE870` | Global 3px focus outline (a lime ring would be invisible on white) |
| `site` / `site-deep` | `#163300` / `#0E0F0C` | — | Public site structure (progress, selected, links) / dark hero band |
| `site-soft` / `site-canvas` | `#E2F6D5` / `#E8EBE6` | — | Tints / page |
| `gold` (name kept) | `#9FE870` + ink text | — | Donate actions only |

- **Shapes:** buttons and Donate links are pills (`rounded-full`), cards `rounded-3xl` (24px), inputs `rounded-xl`.
- **Type:** Inter for Latin (Wise's open substitute for Wise Sans), Cairo for Arabic (Inter has no Arabic glyphs:
  `--font-sans: 'Inter', 'Cairo', …`, both from Bunny Fonts). Public hero headline `font-black` (900), like Wise.
- **Receipt PDF** (mPDF, no CSS variables) uses the same hex: ink band, lime line.
- **RTL:** use logical utilities (`ms-*`, `pe-*`, `start-*`, `end-*`, `rounded-s-*`), never `left/right`.

Everything below this section is the original generated file (history).

---

## Global Rules

### Color Palette

| Role | Hex | CSS Variable |
|------|-----|--------------|
| Primary | `#0891B2` | `--color-primary` |
| On Primary | `#000000` | `--color-on-primary` |
| Secondary | `#22D3EE` | `--color-secondary` |
| On Secondary | `#0F172A` | `--color-on-secondary` |
| Accent/CTA | `#EA580C` | `--color-accent` |
| On Accent/CTA | `#000000` | `--color-on-accent` |
| Background | `#ECFEFF` | `--color-background` |
| Foreground | `#164E63` | `--color-foreground` |
| Card | `#FFFFFF` | `--color-card` |
| Card Foreground | `#164E63` | `--color-card-foreground` |
| Muted | `#E8F1F6` | `--color-muted` |
| Muted Foreground | `#475569` | `--color-muted-foreground` |
| Border | `#A5F3FC` | `--color-border` |
| Destructive | `#DC2626` | `--color-destructive` |
| On Destructive | `#FFFFFF` | `--color-on-destructive` |
| Ring | `#0891B2` | `--color-ring` |

**Color Notes:** Compassion blue + action orange [Accent adjusted from #F97316]

### Typography

- **Heading Font:** Lexend
- **Body Font:** Source Sans 3
- **Mood:** corporate, trustworthy, accessible, readable, professional, clean
- **Google Fonts:** [Lexend + Source Sans 3](https://fonts.googleapis.com/css2?family=Lexend:wght@300;400;500;600;700&family=Source+Sans+3:wght@300;400;500;600;700&display=swap)

**CSS Import:**
```css
@import url('https://fonts.googleapis.com/css2?family=Lexend:wght@300;400;500;600;700&family=Source+Sans+3:wght@300;400;500;600;700&display=swap');
```

### Spacing Variables

| Token | Value | Usage |
|-------|-------|-------|
| `--space-xs` | `4px` / `0.25rem` | Tight gaps |
| `--space-sm` | `8px` / `0.5rem` | Icon gaps, inline spacing |
| `--space-md` | `16px` / `1rem` | Standard padding |
| `--space-lg` | `24px` / `1.5rem` | Section padding |
| `--space-xl` | `32px` / `2rem` | Large gaps |
| `--space-2xl` | `48px` / `3rem` | Section margins |
| `--space-3xl` | `64px` / `4rem` | Hero padding |

### Shadow Depths

| Level | Value | Usage |
|-------|-------|-------|
| `--shadow-sm` | `0 1px 2px rgba(0,0,0,0.05)` | Subtle lift |
| `--shadow-md` | `0 4px 6px rgba(0,0,0,0.1)` | Cards, buttons |
| `--shadow-lg` | `0 10px 15px rgba(0,0,0,0.1)` | Modals, dropdowns |
| `--shadow-xl` | `0 20px 25px rgba(0,0,0,0.15)` | Hero images, featured cards |

---

## Component Specs

### Buttons

```css
/* Primary Button */
.btn-primary {
  background: #EA580C;
  color: #000000;
  padding: 12px 24px;
  border-radius: 8px;
  font-weight: 600;
  transition: all 200ms ease;
  cursor: pointer;
}

.btn-primary:hover {
  opacity: 0.9;
  transform: translateY(-1px);
}

/* Secondary Button */
.btn-secondary {
  background: transparent;
  color: #164E63;
  border: 2px solid #0891B2;
  padding: 12px 24px;
  border-radius: 8px;
  font-weight: 600;
  transition: all 200ms ease;
  cursor: pointer;
}
```

### Cards

```css
.card {
  background: #ECFEFF;
  border-radius: 12px;
  padding: 24px;
  box-shadow: var(--shadow-md);
  transition: all 200ms ease;
  cursor: pointer;
}

.card:hover {
  box-shadow: var(--shadow-lg);
  transform: translateY(-2px);
}
```

### Inputs

```css
.input {
  padding: 12px 16px;
  border: 1px solid #E2E8F0;
  border-radius: 8px;
  font-size: 16px;
  transition: border-color 200ms ease;
}

.input:focus {
  border-color: #0891B2;
  outline: none;
  box-shadow: 0 0 0 3px #0891B220;
}
```

### Modals

```css
.modal-overlay {
  background: rgba(0, 0, 0, 0.5);
  backdrop-filter: blur(4px);
}

.modal {
  background: white;
  border-radius: 16px;
  padding: 32px;
  box-shadow: var(--shadow-xl);
  max-width: 500px;
  width: 90%;
}
```

---

## Style Guidelines

**Style:** Accessible & Ethical

**Keywords:** Accessible, inclusive interface, high contrast, large text (16px+), keyboard navigation, screen reader friendly, accessibility standards aware, focus state, semantic

**Best For:** Government, healthcare, education, inclusive products, large audience, legal compliance, public

**Key Effects:** Clear focus rings (3-4px), ARIA labels, skip links, responsive design, reduced motion, 44x44px touch targets

### Page Pattern

**Pattern Name:** Trust & Authority + Conversion

- **Conversion Strategy:** Security badges. Case studies. Transparent pricing. Low-friction form. Provide pause/stop and stop the logo carousel on focus, hover, and reduced motion. Previous/next controls provide the keyboard equivalent; pause offscreen/hidden and render a static logo set under reduced motion.
- **CTA Placement:** Contact Sales / Get Quote (primary) + Nav
- **Section Order:** Hero (mission/credibility) > Proof (logos, certs, stats) > Solution overview > Clear CTA path

---

## Anti-Patterns (Do NOT Use)

- ❌ No impact data
- ❌ Hidden financials

### Additional Forbidden Patterns

- ❌ **Emojis as icons** — Use SVG icons (Heroicons, Lucide, Simple Icons)
- ❌ **Missing cursor:pointer** — All clickable elements must have cursor:pointer
- ❌ **Layout-shifting hovers** — Avoid scale transforms that shift layout
- ❌ **Low contrast text** — Maintain 4.5:1 minimum contrast ratio
- ❌ **Instant state changes** — Always use transitions (150-300ms)
- ❌ **Invisible focus states** — Focus states must be visible for a11y

---

## Pre-Delivery Checklist

Before delivering any UI code, verify:

- [ ] No emojis used as icons (use SVG instead)
- [ ] All icons from consistent icon set (Heroicons/Lucide)
- [ ] `cursor-pointer` on all clickable elements
- [ ] Hover states with smooth transitions (150-300ms)
- [ ] Light mode: text contrast 4.5:1 minimum
- [ ] Focus states visible for keyboard navigation
- [ ] `prefers-reduced-motion` respected
- [ ] Responsive: 375px, 768px, 1024px, 1440px
- [ ] No content hidden behind fixed navbars
- [ ] No horizontal scroll on mobile
