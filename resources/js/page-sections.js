const headingSelector = 'h2, h3, h4, h5, h6';

function isInsideClosedDetails(heading) {
    for (let details = heading.closest('details:not([open])'); details; details = details.parentElement?.closest('details:not([open])')) {
        const summary = [...details.children].find((child) => child.tagName === 'SUMMARY');
        if (!summary?.contains(heading)) return true;
    }
    return false;
}

export function initPageSections() {
    const navigation = document.querySelector('[data-page-sections]');
    const content = document.querySelector('[data-page-sections-content]');
    const links = navigation?.querySelector('[data-page-section-links]');
    if (!navigation || !content || !links) return;

    const update = () => {
        const fragment = document.createDocumentFragment();
        let count = 0;
        content.querySelectorAll(headingSelector).forEach((heading) => {
            const label = heading.textContent.replace(/\s+/g, ' ').trim();
            if (!label || heading.closest('[hidden], [aria-hidden="true"], .sr-only, dialog, [role="dialog"]')
                || isInsideClosedDetails(heading) || heading.getClientRects().length === 0
                || getComputedStyle(heading).visibility === 'hidden') return;

            if (!heading.id || document.getElementById(heading.id) !== heading) {
                const slug = label.toLocaleLowerCase().replace(/[^\p{L}\p{N}]+/gu, '-').replace(/^-|-$/g, '') || 'heading';
                const base = `page-section-${slug}`;
                let id = base;
                let suffix = 2;
                while (document.getElementById(id)) id = `${base}-${suffix++}`;
                heading.id = id;
            }
            if (!heading.classList.contains('page-sections-target')) heading.classList.add('page-sections-target');
            const link = document.createElement('a');
            link.className = 'page-sections__link';
            link.href = `#${encodeURIComponent(heading.id)}`;
            link.textContent = label;
            fragment.appendChild(link);
            count++;
        });
        links.replaceChildren(fragment);
        navigation.hidden = count === 0;
    };

    let scheduled = false;
    const schedule = () => {
        if (scheduled) return;
        scheduled = true;
        requestAnimationFrame(() => {
            scheduled = false;
            update();
        });
    };
    const containsHeading = (node) => node.nodeType === Node.ELEMENT_NODE
        && (node.matches(headingSelector) || node.querySelector(headingSelector));
    const observer = new MutationObserver((mutations) => {
        if (mutations.some((mutation) => {
            const target = mutation.target.nodeType === Node.ELEMENT_NODE ? mutation.target : mutation.target.parentElement;
            if (!target) return false;
            if (target.matches(headingSelector) || target.closest(headingSelector)) return true;
            if (mutation.type === 'attributes') return Boolean(target.querySelector(headingSelector));
            return [...mutation.addedNodes, ...mutation.removedNodes].some(containsHeading);
        })) schedule();
    });

    update();
    observer.observe(content, {
        subtree: true,
        childList: true,
        characterData: true,
        attributes: true,
        attributeFilter: ['hidden', 'style', 'class', 'open', 'aria-hidden'],
    });
}
