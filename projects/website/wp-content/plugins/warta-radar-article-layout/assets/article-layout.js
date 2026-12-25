(() => {
    'use strict';

    const config = window.WRArticleLayout;
    if (!config || !config.postApi || !config.adApi) return;

    const allowedTags = new Set([
        'a', 'b', 'blockquote', 'br', 'caption', 'col', 'colgroup', 'dd', 'div',
        'dl', 'dt', 'em', 'figcaption', 'figure', 'h2', 'h3', 'h4', 'h5', 'h6',
        'hr', 'i', 'img', 'li', 'ol', 'p', 'small', 'span', 'strong', 'sub',
        'sup', 'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'u', 'ul'
    ]);
    const voidTags = new Set(['br', 'hr', 'img', 'col']);
    const contentState = new WeakMap();
    let adMarkupPromise;
    let refreshTimer;
    let homepageAdsPromise;
    let homepageEditorialPromise;
    let promotedEditorPick = null;
    let promotedHeadlineId = 0;

    function safeUrl(value) {
        try {
            const url = new URL(value, window.location.origin);
            return ['http:', 'https:'].includes(url.protocol) ? url.href : '';
        } catch {
            return '';
        }
    }

    function copySafeAttributes(source, target, tag) {
        if (source.className && /^[a-zA-Z0-9 _-]+$/.test(source.className)) {
            target.className = source.className;
        }

        if (tag === 'a') {
            const href = safeUrl(source.getAttribute('href') || '');
            if (href) target.href = href;
            const title = source.getAttribute('title');
            if (title) target.title = title;
            if (source.getAttribute('target') === '_blank') {
                target.target = '_blank';
                target.rel = 'noopener noreferrer';
            }
        }

        if (tag === 'img') {
            const src = safeUrl(source.getAttribute('src') || '');
            if (!src) return false;
            target.src = src;
            target.alt = source.getAttribute('alt') || '';
            target.loading = 'lazy';
            target.decoding = 'async';
            ['width', 'height'].forEach((name) => {
                const value = source.getAttribute(name);
                if (value && /^\d{1,5}$/.test(value)) target.setAttribute(name, value);
            });
        }

        if (tag === 'td' || tag === 'th' || tag === 'col') {
            ['colspan', 'rowspan', 'scope'].forEach((name) => {
                const value = source.getAttribute(name);
                if (value && /^\d{1,3}$/.test(value)) target.setAttribute(name, value);
            });
        }

        return true;
    }

    function sanitizeNode(node, destination) {
        if (node.nodeType === Node.TEXT_NODE) {
            destination.appendChild(document.createTextNode(node.nodeValue || ''));
            return;
        }
        if (node.nodeType !== Node.ELEMENT_NODE) return;

        const tag = node.tagName.toLowerCase();
        if (!allowedTags.has(tag)) {
            Array.from(node.childNodes).forEach((child) => sanitizeNode(child, destination));
            return;
        }

        const clean = document.createElement(tag);
        if (!copySafeAttributes(node, clean, tag)) return;
        if (!voidTags.has(tag)) {
            Array.from(node.childNodes).forEach((child) => sanitizeNode(child, clean));
        }
        destination.appendChild(clean);
    }

    function sanitizeArticleHtml(html) {
        const parsed = new DOMParser().parseFromString(html, 'text/html');
        const fragment = document.createDocumentFragment();
        Array.from(parsed.body.childNodes).forEach((node) => sanitizeNode(node, fragment));
        return fragment;
    }

    async function getAds() {
        if (!adMarkupPromise) {
            adMarkupPromise = fetch(config.adApi, { credentials: 'same-origin' })
                .then((response) => response.ok ? response.json() : {})
                .catch(() => ({}));
        }
        return adMarkupPromise;
    }

    function createAdBlock(position, markup) {
        if (!markup) return null;
        const block = document.createElement('aside');
        block.className = 'wral-ad-block';
        block.setAttribute('aria-label', 'Iklan');

        const label = document.createElement('div');
        label.className = 'wral-ad-label';
        label.textContent = 'PARIWARA / IKLAN';
        block.appendChild(label);

        const content = document.createElement('div');
        content.className = 'wral-ad-content';
        content.innerHTML = markup;
        block.appendChild(content);
        block.dataset.position = position;
        return block;
    }

    function homepageSlots() {
        const main = document.querySelector('main');
        if (!main) return {};

        const header = document.querySelector('header');
        const navigation = header?.querySelector('nav');
        const navigationSection = navigation?.parentElement?.parentElement;
        const brandPromo = [...(header?.querySelectorAll('a[rel*="sponsored"]') || [])]
            .find((anchor) => /MITRA\s+WRMI/i.test(anchor.innerText || ''));
        const sidebar = main.querySelector('aside.lg\\:col-span-4');
        const headlineGrid = main.querySelector('section.space-y-6 > .grid');
        const headlineColumn = headlineGrid?.querySelector(':scope > div.lg\\:col-span-8');
        const editorPickColumn = headlineGrid?.querySelector(':scope > div.lg\\:col-span-4');
        const topAnchor = main.firstElementChild;
        const cards = [...main.querySelectorAll('div.w-full.relative.group.my-4')];
        const legacy = {};

        cards.forEach((card) => {
            const text = card.innerText || '';
            ['top', 'header', 'feed', 'sidebar'].forEach((position) => {
                const label = new RegExp(`PARIWARA\\s*\\/\\s*IKLAN\\s*\\(\\s*${position}\\s*\\)`, 'i');
                if (!legacy[position] && label.test(text)) legacy[position] = card;
            });
        });

        return {
            main, header, navigation, navigationSection, brandPromo, sidebar,
            headlineColumn, editorPickColumn, topAnchor, legacy
        };
    }

    function getHomepageAds() {
        if (!config.homeAdsApi) return Promise.resolve({});
        if (!homepageAdsPromise) {
            homepageAdsPromise = fetch(config.homeAdsApi, { credentials: 'same-origin' })
                .then((response) => response.ok ? response.json() : {})
                .catch(() => ({}));
        }
        return homepageAdsPromise;
    }

    function getHomepageEditorial() {
        if (!config.editorialApi) return Promise.resolve({ headlineSecondId: 0 });
        if (!homepageEditorialPromise) {
            homepageEditorialPromise = fetch(config.editorialApi, { credentials: 'same-origin' })
                .then((response) => response.ok ? response.json() : { headlineSecondId: 0 })
                .catch(() => ({ headlineSecondId: 0 }));
        }
        return homepageEditorialPromise;
    }

    function placeHomepageAd(position, data, slots) {
        const key = `wral-home-ad-${position}`;
        let wrapper = document.getElementById(key);
        if (!data || !data.markup) {
            wrapper?.remove();
            slots.legacy[position]?.remove();
            return;
        }

        if (!wrapper) {
            wrapper = document.createElement('div');
            wrapper.id = key;
            wrapper.className = `wral-home-ad wral-home-ad-${position}`;
            wrapper.dataset.wralManaged = 'true';
        }

        const adId = data.markup.match(/data-wrmi-ad-id="(\d+)"/)?.[1] || '';
        const unchanged = wrapper.dataset.creative === data.markup
            && wrapper.dataset.adId === adId
            && wrapper.dataset.label === data.label;

        if (!unchanged) {
            const label = document.createElement('div');
            label.className = 'wral-ad-label';
            label.textContent = `PARIWARA / IKLAN (${data.label || position.toUpperCase()})`;
            const creative = document.createElement('div');
            creative.className = 'wral-ad-content';
            creative.innerHTML = data.markup;
            wrapper.replaceChildren(label, creative);
            wrapper.dataset.creative = data.markup;
            wrapper.dataset.adId = adId;
            wrapper.dataset.label = data.label || position.toUpperCase();
        }

        const legacyCard = slots.legacy[position];
        if (legacyCard?.isConnected && legacyCard !== wrapper) {
            legacyCard.replaceWith(wrapper);
        } else if (position === 'logo') {
            if (slots.brandPromo?.isConnected && slots.brandPromo !== wrapper) {
                slots.brandPromo.replaceWith(wrapper);
            } else if (slots.brandPromo?.parentElement && !slots.brandPromo.parentElement.contains(wrapper)) {
                slots.brandPromo.parentElement.append(wrapper);
            }
        } else if (position === 'top') {
            if (slots.navigationSection?.parentElement) {
                if (slots.navigationSection.previousElementSibling !== wrapper) {
                    slots.navigationSection.before(wrapper);
                }
            } else if (slots.header) {
                if (slots.header.firstElementChild !== wrapper) {
                    slots.header.prepend(wrapper);
                }
            } else if (slots.topAnchor?.isConnected && slots.topAnchor !== wrapper) {
                slots.topAnchor.before(wrapper);
            }
        } else if (position === 'header') {
            if (slots.topAnchor?.isConnected && slots.topAnchor !== wrapper
                && slots.topAnchor.previousElementSibling !== wrapper) {
                slots.topAnchor.before(wrapper);
            }
        } else if (position === 'sidebar') {
            if (slots.sidebar) {
                if (!slots.sidebar.contains(wrapper)) slots.sidebar.prepend(wrapper);
            }
        } else if (position === 'feed') {
            const latestHeading = [...slots.main.querySelectorAll('h2')]
                .find((heading) => /Berita Terbaru/i.test(heading.textContent || ''));
            const latestSection = latestHeading?.closest('section');
            const feedGrid = latestSection?.querySelector('div.grid');
            if (feedGrid && !feedGrid.contains(wrapper)) {
                const articles = [...feedGrid.querySelectorAll(':scope > article')];
                const insertionPoint = articles[Math.min(3, articles.length - 1)];
                if (insertionPoint) insertionPoint.after(wrapper);
                else feedGrid.append(wrapper);
            }
        }
    }

    function createSecondaryHeadline(data, sourceCard, postId) {
        const card = document.createElement('article');
        card.id = 'wral-home-secondary-headline';
        card.className = 'wral-secondary-headline';
        card.dataset.articleId = String(postId);

        const imageFrame = document.createElement('div');
        imageFrame.className = 'wral-secondary-headline-image';
        if (safeUrl(data.image || '')) {
            const image = document.createElement('img');
            image.src = safeUrl(data.image);
            image.alt = data.imageCaption || data.title || '';
            image.loading = 'eager';
            image.decoding = 'async';
            imageFrame.appendChild(image);
        }

        const body = document.createElement('div');
        body.className = 'wral-secondary-headline-body';

        const badge = document.createElement('span');
        badge.className = 'wral-secondary-headline-badge';
        badge.textContent = 'Headline Utama 2';

        const meta = document.createElement('div');
        meta.className = 'wral-secondary-headline-meta';
        meta.textContent = [data.category, data.timeAgo, data.readTime]
            .filter(Boolean)
            .join('  •  ');

        const title = document.createElement('h3');
        title.textContent = data.title || '';

        const summary = document.createElement('p');
        summary.textContent = data.summary || '';

        body.append(badge, meta, title, summary);
        card.append(imageFrame, body);
        card.addEventListener('click', () => sourceCard.click());

        return card;
    }

    function syncSecondaryHeadline(slots, postId) {
        const id = Number(postId) || 0;
        const existing = document.getElementById('wral-home-secondary-headline');
        const primaryId = Number(window.wartaRadarWP?.headlineArticleId) || 0;

        if (id && id !== primaryId && existing?.dataset.articleId === String(id)
            && promotedEditorPick?.isConnected) {
            return;
        }

        if (promotedEditorPick?.isConnected) promotedEditorPick.hidden = false;
        promotedEditorPick = null;
        promotedHeadlineId = 0;
        existing?.remove();

        if (!id || id === primaryId || !slots.headlineColumn || !slots.editorPickColumn) return;

        const data = (window.wartaRadarWP?.articles || []).find((article) => Number(article.wpId) === id);
        if (!data || data.is_podcast) return;

        const sourceCard = [...slots.editorPickColumn.querySelectorAll('article')]
            .find((article) => article.innerText.includes(data.title));
        if (!sourceCard) return;

        const card = createSecondaryHeadline(data, sourceCard, id);
        const primaryCard = slots.headlineColumn.querySelector(':scope > article');
        if (primaryCard) primaryCard.after(card);
        else slots.headlineColumn.append(card);

        sourceCard.hidden = true;
        promotedEditorPick = sourceCard;
        promotedHeadlineId = id;
    }

    async function syncHomepageAds() {
        if (document.getElementById('article-modal-scroll-container')) return;
        const slots = homepageSlots();
        if (!slots.main) return;
        const [ads, editorial] = await Promise.all([
            getHomepageAds(),
            getHomepageEditorial()
        ]);
        if (!document.body.contains(slots.main) || document.getElementById('article-modal-scroll-container')) return;
        ['logo', 'top', 'header', 'feed', 'sidebar'].forEach((position) => {
            placeHomepageAd(position, ads[position], slots);
        });
        syncSecondaryHeadline(slots, editorial?.headlineSecondId);
    }

    function getArticleId(modal) {
        for (const node of modal.querySelectorAll('span')) {
            const match = (node.textContent || '').trim().match(/^ID\s*#(\d+)$/i);
            if (match) return Number(match[1]);
        }
        return 0;
    }

    function addAds(contentRoot, ads) {
        const headerAd = createAdBlock('header', ads.header);
        const midAd = createAdBlock('mid_content', ads.mid_content);
        const articleAd = createAdBlock('article', ads.article);
        const paragraphs = Array.from(contentRoot.children).filter((node) =>
            /^H[2-6]$|^P$|^BLOCKQUOTE$|^UL$|^OL$|^FIGURE$/.test(node.tagName)
        );

        if (headerAd) contentRoot.prepend(headerAd);

        if (midAd && paragraphs.length > 2) {
            const insertAfter = paragraphs[Math.min(4, Math.max(2, Math.floor(paragraphs.length / 2))) - 1];
            insertAfter.after(midAd);
        } else if (midAd) {
            contentRoot.appendChild(midAd);
        }

        if (articleAd) contentRoot.appendChild(articleAd);
    }

    async function renderArticle(modal, contentRoot, postId) {
        const previous = contentState.get(contentRoot);
        if (previous && previous.postId === postId && previous.html === contentRoot.innerHTML) return;
        if (previous && previous.postId === postId && previous.pending) return;

        contentState.set(contentRoot, { postId, pending: true, html: contentRoot.innerHTML });

        try {
            const [postResponse, ads] = await Promise.all([
                fetch(`${config.postApi}${postId}?_embed=1`, { credentials: 'same-origin' }),
                getAds()
            ]);
            if (!postResponse.ok) throw new Error('Artikel tidak dapat dimuat.');
            const post = await postResponse.json();
            if (!post.content || typeof post.content.rendered !== 'string') return;

            const currentModal = document.getElementById('article-modal-scroll-container');
            if (!currentModal || currentModal !== modal || getArticleId(currentModal) !== postId) return;
            const currentRoot = currentModal.querySelector('div.font-editorial.text-stone-800');
            if (!currentRoot || currentRoot !== contentRoot) return;

            contentRoot.replaceChildren(sanitizeArticleHtml(post.content.rendered));
            addAds(contentRoot, ads || {});
            contentRoot.classList.add('wral-article-content');
            contentState.set(contentRoot, {
                postId,
                pending: false,
                html: contentRoot.innerHTML
            });
        } catch (error) {
            contentState.delete(contentRoot);
        }
    }

    function refreshArticle() {
        window.clearTimeout(refreshTimer);
        refreshTimer = window.setTimeout(() => {
            const modal = document.getElementById('article-modal-scroll-container');
            if (!modal) {
                syncHomepageAds();
                return;
            }
            const postId = getArticleId(modal);
            const contentRoot = modal.querySelector('div.font-editorial.text-stone-800');
            if (postId && contentRoot) renderArticle(modal, contentRoot, postId);
        }, 100);
    }

    const observer = new MutationObserver(refreshArticle);
    observer.observe(document.body, { childList: true, subtree: true });
    refreshArticle();
})();
