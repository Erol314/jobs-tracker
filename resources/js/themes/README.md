# Themes

A theme changes how the whole app looks (Settings → Appearance → Theme). Light / dark / system is a separate choice
that works inside a theme, if the theme has a dark look.

## Adding one

Make a folder here named after the theme (`a-z`, `0-9`, `-`; not `default`) with two files:

- `theme.json`: `{ "label": "Shown in Settings", "modes": ["light", "dark"] }`. Use `["light"]` or `["dark"]` for a
  theme with one look: the app then keeps that look while it is on, whatever light / dark / system says.
- `theme.css`: plain CSS, no Tailwind. Nothing else has to change: Vite builds every `theme.css` as a file of its
  own, the server sends only the picked one, and the settings page lists every `theme.json`.

The theme's card in Settings → Appearance draws a tiny app window from the theme's own variables (`--background`, or
`--theme-wallpaper` when it has one, `--sidebar`, `--card`, `--foreground`, `--primary`, `--border`), read from
`theme.css` (`lib/themePreviews.ts`, served as `virtual:theme-previews`). Nothing to add for it: while `composer dev`
runs, a theme added, changed or removed updates its card on the open page.

`theme.json` may also say `"wallpaper": true` (the theme shows a picture behind the app: Settings then offers the
Background picker), `"note"` (a line shown under the theme picker while the theme is on) and `"minContrast"` (a contrast
bar above the 4.5:1 every theme meets, such as 7 for WCAG AAA; the contrast test holds the theme to it).
`"forContrast": true` marks a theme made for people who need more contrast: when their system asks for it
(`prefers-contrast: more`), Settings → Appearance points to it.

## Wallpapers

A wallpaper is a preset in `public/wallpapers/<id>/` (drawn by `scripts/wallpapers/build.mjs`, see
`app/Support/Wallpapers.php`), the owner's own upload (made to fit by `app/Support/WallpaperImage.php`) or none. The
app puts the picked one on `<html>` as full `background` values: `--app-wallpaper-light` and `--app-wallpaper-dark`,
sharp, and `--app-wallpaper-frost-light` and `--app-wallpaper-frost-dark`, a blurred copy for panels that look
frosted without blurring live (Frosted Glass: the copy as a panel's last background layer, `background-attachment:
fixed` so it lines up with the sharp picture behind, under the tint the panel would have anyway). A theme that shows wallpapers draws them, and its own background (`--theme-wallpaper`)
when none is set. Pictures are shown as they are, so such a theme sets its `--backdrop` to black in a light look and
white in a dark one, and its see-through colours are strong enough for text over any picture (`themeContrast.test.ts`
checks both; a card, button or hover fill counts as lying on the page or the sidebar). In the inset layout the
sidebar's colour is also painted behind the whole page (`[data-slot='sidebar-wrapper']`): clear it, or two tints
cover the picture. Blur live only on small layers.

## Rules (`themes.test.ts` checks them)

- **Every selector starts with `:root[data-theme='<id>']`**, so the stylesheet does nothing while another theme is on.
  That prefix also wins over `.dark`.
- **Style what the app has, through its colour variables and `data-slot` attributes** (`[data-slot='button']`,
  `[data-slot='card']`...). Components colour themselves only through the variables in `resources/css/app.css`
  (`themeContract.test.ts`), so setting those variables already recolours everything. A `data-slot` a theme uses must
  exist in some component. If a theme needs a hook the app lacks, add a neutral `data-slot` to the component; never
  change a component's markup or behaviour for one theme.
- **A theme that redraws a field's or button's border or shadow redraws its states too**: `:focus-visible` and
  `[aria-invalid='true']` (a wrong field, red in the app). Its rule wins over the app's, so without them the focus or
  the red frame is gone in that theme only.
- **Text is readable: 4.5:1 or more** for every text/background pair of colour variables (`--X-foreground` on `--X`,
  status text on its soft panel and on the card; `themeContrast.test.ts`). An authentic look may break it only for
  text that carries no meaning, such as disabled grey, and only as an entry in that test's `ALLOWED` list with a
  reason naming the theme. Body text, verdicts, status and destructive actions always pass.
- **A see-through colour needs a `--backdrop`:** the solid colour behind it where text is hardest to read (the
  wallpaper's darkest spot in a light look, its lightest in a dark one). The contrast test lays see-through
  backgrounds over it; without one they fail. A dark look (`:root[data-theme='<id>'].dark`) inherits what its light
  look sets, so it must set again every colour that differs.
- **The app never names a theme.** No `if (theme === ...)` outside this folder.
- Keep the stylesheet outside any `@layer`: rules outside a layer win over Tailwind's utilities without `!important`.
- Tailwind does not read this folder (`@source not` in `app.css`), so nothing here adds to the app's own stylesheet.
  Code a theme adds later (a Vue component) styles itself in its `theme.css`, not with utility classes.

## Rules of the look (`rules.json`, checked by `npm run widths`)

Each theme says in its `rules.json` what makes it look like itself, as a few CSS facts that must hold on every page:
square corners and the teal desktop in Windows 95, the `> ` prompt and `[ BUTTONS ]` in Terminal, pill buttons in
Liquid Glass, the neon glow in Synthwave. `npm run widths`
(CI job `widths`) opens every page in every theme and fails on an element that breaks one, so a new component that
brings the app's default look into a theme is caught, not only seen by chance. Taste a rule can't state is for the
ui-changes pages.

```json
[
    {
        "rule": "Square corners",
        "on": "boxes",
        "css": "border-top-left-radius",
        "is": "0px",
        "except": ["input[type=radio]"]
    }
]
```

- `rule`: the name a failure shows. `css`: the computed property to read.
- `on`: `boxes` (visible elements that draw a border, background or shadow), `text` (visible elements with text of
  their own), or a CSS selector.
- One way to judge: `is` (exact value), `matches` (a regular expression, case ignored), `maxShadowBlur` (px, for
  `box-shadow`), `solid` (`true`: a background is fully opaque or fully clear; `false`: see-through).
- `except`: selectors of elements (and what is inside them) the rule leaves out, when the original looks that way too.
- `pseudo`: `::before` or `::after`, to read what the theme draws there (Terminal's `> ` prompt, Synthwave's grid).
- `mode`: `light` or `dark`, for a rule that holds in one look only. A theme is checked in each look it has.
- `source`: the page that defines the original look (a spec, a design guide), for a rule taken from it. A rule with
  no source is the theme's own choice, or a rule of this app (speed, readability).

Write the rules from what defines the original look (its spec or a design guide, linked in `source`) and from what
the theme's header comment promises, and read the real values first (a page's computed style in DevTools): a rule
states what is already true, so it fails only when something changes. Where a theme leaves the original on purpose
(Solarized's text colours, moved for WCAG AA), its header comment says what and why.

`theme.json` stays what the settings page shows: it goes into the app's JavaScript, `rules.json` does not.

## Speed

A theme's stylesheet is downloaded only by those who picked it, but for them it runs on every page, so:

- no `:has()` on the board, whose cards change while you drag them; add a `data-slot` instead;
- no `backdrop-filter` or `filter: blur()` on cards or anything repeated, only on a few large surfaces (panel,
  header, dialogs);
- shadows with 0 blur (cheap) rather than large blurred ones; nothing animated behind a blur;
- an SVG filter in `backdrop-filter` (a file in the theme's folder, as `url('./file.svg#id')`: Vite bundles it) is
  drawn only by Chromium, and another browser may drop the whole filter list with it. Put it on a layer of its own
  (`::before`) and the blur on another (`::after`), as `liquid-glass/theme.css` does, so the blur always stays.

Check a board with about 100 cards while dragging one: DevTools Performance at 4x CPU slowdown should look the same
as the default theme.
