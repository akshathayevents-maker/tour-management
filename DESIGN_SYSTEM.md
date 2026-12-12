# Meridian Design System — Premium SaaS Standard

Derived from direct analysis of 12 reference screenshots (travel CRMs, premium
analytics dashboards, loyalty/trip platforms). This file is the binding
standard for every future screen and redesign in this app. When a request
conflicts with this file, flag the conflict before implementing — don't
silently revert to generic admin-dashboard patterns.

## What the references have in common (and what we've been missing)

The single biggest tell that separates "admin template" from "premium
product" in every reference: **numbers are not boxed.** Stat cards with a
bordered rectangle, an icon chip, a label, a number and a subtext crammed
inside — that pattern appears in *none* of the 12 references. Replace it.

1. **One accent hue, used sparingly.** Nexora AI and himetrica use a single
   orange; Miles Mosaic uses navy + one warm highlight. Never more than one
   saturated accent color on screen at once. Everything else is neutral
   (ink/navy text, slate secondary, soft dividers).
2. **Metrics are typographic, not boxed.** Big tabular numbers (32–56px),
   a small label above or below, separated by whitespace or a hairline
   divider — never a bordered card per metric. See Nexora AI's 5-metric row
   and himetrica's KPI strip: no card borders between them, just spacing and
   optional 1px dividers.
3. **Real travel imagery is content, not decoration.** Velio and TripKit use
   actual destination photographs with a gradient-overlay caption
   (destination, dates, "starts in N days") — this is the #1 thing that
   makes a travel product feel like a travel product instead of a generic
   CRM. A generic icon-in-a-circle is never a substitute for this.
4. **Lists are plain rows, not nested cards.** Miles Mosaic's "Needs
   attention" and Voyage's trip pipeline use flat rows separated by a
   hairline border-top, grouped under a plain section label — not each item
   wrapped in its own bordered/shadowed card.
5. **Hero sections commit.** Large serif or confident sans headline
   (24–36px), one line of real business context, 1 primary + 1–2 ghost
   actions. TripKit and Velio hero banners use a full-bleed photo; ours
   should use a confident typographic hero (navy panel) since we don't have
   per-company destination photography — but it must still read as
   "designed", not "admin welcome banner".
6. **Depth comes from tone shifts, not shadows.** Dark-theme references
   (Nexora AI, himetrica, Atlas.os) separate panels with a slightly
   different background tone and a 1px border — heavy drop shadows and
   rounded-everywhere cards appear nowhere.
7. **Sidebar is minimal and consistent.** Icon + label, generous vertical
   rhythm, one active-state treatment (subtle tinted pill, not a gradient or
   glow). Logo top, account bottom. (Already matches our current sidebar —
   keep it.)
8. **Status is a word + a dot/pill, not a coloured card.** "CONFIRMED" /
   "Payment on site" / "Ready" as small pill badges inline in a row — status
   meaning is never carried by an entire card's background color.
9. **Three-pane CRM pattern (Voyage reference) is the right model for
   pipeline-style pages**: nav → record list with stage tabs → detail panel
   of the selected record. Relevant to Leads/Enquiries pipeline views, not
   just the dashboard — note for future redesigns of those pages.

## Hard rules (do not violate)

- No stat value may sit inside a bordered-rectangle-with-icon-chip card.
  Use typographic hierarchy + spacing/dividers instead.
- No more than one saturated accent color per screen. Success/warning/danger
  stay universal green/amber/red for real status meaning only — they are not
  "accent colors" to decorate with.
- Every list of records (bookings, activity, attention items) renders as
  flat rows with hairline dividers inside one container — never N separate
  bordered cards for what is conceptually one list.
- A travel-domain visual (destination name treated typographically large,
  or an actual photo where we have one — e.g. login page assets) must appear
  somewhere prominent above the fold. Never substitute a generic Heroicon in
  a colored circle for this.
- Empty/healthy states are one compact line, never a padded card taking the
  same vertical space as a populated list.
- Never fabricate data (trends, percentages, photos per booking) that the
  schema doesn't actually support — if a reference pattern needs data we
  don't have (e.g. a real photo per trip), substitute honestly (typographic
  treatment) rather than faking it with stock imagery.
- Audit the existing controller/view/tests before touching anything — same
  standing rule as always. Never invent fields or break tenant isolation.

## Process rule for future design requests

For any request that says "redesign X" at this scope (a whole page/dashboard,
not a small tweak): propose the composition in writing first (what occupies
each region, which real data backs it, how it differs from before) and wait
for explicit go-ahead before editing Blade/CSS. Small, obviously-scoped fixes
(a form, one panel, a color contrast issue) don't need this — use judgment.
