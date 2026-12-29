# Windows 95 desktop (reference, not wired in)

The taskbar, Start menu, movable windows, desktop icons and extra windows (iframes, `framed.ts`) from PR #21. The
look itself is on main in `../theme.css`. Nothing here is loaded: the app never names a theme, so this code waits
for the theme's shell hook (part B and later in the plan), which will mount it from the theme folder.
