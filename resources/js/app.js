import './bootstrap';

/**
 * Skeleton shimmer otomatis untuk gambar di seluruh website (publik & admin).
 */
(function () {
    const FALLBACK_TIMEOUT_MS = 8000;

    function shouldSkipImage(img) {
        if (!(img instanceof HTMLImageElement)) return true;
        if (img.hasAttribute('data-no-skeleton')) return true;
        if (img.classList.contains('hidden')) return true;

        const srcAttr = (img.getAttribute('src') || '').trim();
        if (!srcAttr || srcAttr.startsWith('blob:') || srcAttr.startsWith('data:')) {
            return true;
        }
        if (srcAttr.includes('clicked-picked-logo')) {
            return true;
        }
        return false;
    }

    function addClass(el, cls) {
        if (el && !el.classList.contains(cls)) {
            el.classList.add(cls);
        }
    }

    function removeClass(el, cls) {
        if (el && el.classList.contains(cls)) {
            el.classList.remove(cls);
        }
    }

    function resolveHost(img) {
        const explicit = img.closest('.img-skeleton');
        if (explicit) return explicit;

        const parent = img.parentElement;
        if (!parent || parent === document.body) return null;

        addClass(parent, 'img-skeleton');
        return parent;
    }

    function markLoaded(img, host) {
        removeClass(img, 'is-img-loading');
        if (host && !(img.hasAttribute('data-slide-item') && img.classList.contains('opacity-0'))) {
            addClass(host, 'is-loaded');
        }
    }

    function trackImage(img) {
        if (shouldSkipImage(img)) {
            removeClass(img, 'is-img-loading');
            addClass(img.closest('.img-skeleton'), 'is-loaded');
            return;
        }

        const host = resolveHost(img);
        if (!host) return;

        const activeSrc = img.getAttribute('src') || img.currentSrc || '';
        img.dataset.skeletonTrackedSrc = activeSrc;

        if (img.complete) {
            markLoaded(img, host);
            return;
        }

        // Slide non-aktif di carousel tidak menahan status shimmer pada kartu utama
        const isHiddenCarouselSlide = img.hasAttribute('data-slide-item') && img.classList.contains('opacity-0');
        addClass(img, 'is-img-loading');
        if (!isHiddenCarouselSlide) {
            removeClass(host, 'is-loaded');
        }

        if (img.dataset.skeletonBound !== '1') {
            img.dataset.skeletonBound = '1';

            const finish = () => {
                if (img._skeletonTimer) {
                    clearTimeout(img._skeletonTimer);
                    img._skeletonTimer = null;
                }
                markLoaded(img, resolveHost(img));
            };

            img.addEventListener('load', finish);
            img.addEventListener('error', finish);
        }

        if (img._skeletonTimer) clearTimeout(img._skeletonTimer);
        img._skeletonTimer = setTimeout(() => markLoaded(img, host), FALLBACK_TIMEOUT_MS);
    }

    function scan(root = document) {
        root.querySelectorAll?.('img').forEach(trackImage);
    }

    window.initImageSkeletons = scan;

    function boot() {
        scan(document);

        if (typeof MutationObserver === 'undefined' || !document.body) return;

        const observer = new MutationObserver((mutations) => {
            for (const m of mutations) {
                if (m.type === 'attributes' && m.attributeName === 'src' && m.target instanceof HTMLImageElement) {
                    const nextSrc = m.target.getAttribute('src') || m.target.currentSrc || '';
                    if (nextSrc !== (m.target.dataset.skeletonTrackedSrc || '')) {
                        trackImage(m.target);
                    }
                } else if (m.type === 'childList') {
                    m.addedNodes.forEach((node) => {
                        if (node instanceof HTMLImageElement) {
                            trackImage(node);
                        } else if (node instanceof Element) {
                            scan(node);
                        }
                    });
                }
            }
        });

        observer.observe(document.body, {
            childList: true,
            subtree: true,
            attributes: true,
            attributeFilter: ['src'],
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
