// A page scrolls with the browser window, or inside a window of its own in the Windows 95 theme.

const ownWindow = () => {
    const page = document.querySelector("[data-slot='sidebar-inset']");

    return page && getComputedStyle(page).overflowY === 'auto' ? page : null;
};

export const pageScrollTop = (): number =>
    ownWindow()?.scrollTop ?? window.scrollY;

export const scrollPageTo = (top: number): void =>
    (ownWindow() ?? window).scrollTo(0, top);

/** Restyled scrollbars can keep their old size on screen when the page in the window changes; this draws them anew. */
export const redrawScrollbars = (): void => {
    const page = ownWindow();
    if (!(page instanceof HTMLElement)) return;
    page.style.overflow = 'hidden';
    void page.offsetHeight;
    page.style.overflow = '';
};
