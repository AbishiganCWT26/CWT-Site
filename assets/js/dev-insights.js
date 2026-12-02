(() => {
    const feed = document.querySelector('[data-dev-feed]');
    if (!feed) return;

    const controls = feed.querySelector('[data-dev-controls]');
    const search = feed.querySelector('input');
    const results = feed.querySelector('#ins-dev-results');
    const status = feed.querySelector('[data-dev-status]');
    const more = feed.querySelector('[data-dev-more]');
    const retry = feed.querySelector('[data-dev-retry]');
    const batchSize = 6;
    const dateFormat = new Intl.DateTimeFormat('en', {
        year: 'numeric', month: 'short', day: 'numeric', timeZone: 'UTC'
    });
    let articles = [];
    let matches = [];
    let shown = 0;

    function makeElement(tag, className, text) {
        const element = document.createElement(tag);
        element.className = className;
        element.textContent = text;
        return element;
    }

    function makeCard(article) {
        const card = makeElement('article', 'ins-card', '');
        const link = makeElement('a', 'ins-card-link', '');
        link.href = './insight-detail?dev=' + article.id;
        const body = makeElement('div', 'ins-card-body', '');
        const timestamp = Date.parse(article.date);
        const attribution = [article.author, Number.isNaN(timestamp) ? '' : dateFormat.format(timestamp)]
            .filter(Boolean).join(' · ');
        body.append(
            makeElement('span', 'ins-card-tag', article.topic),
            makeElement('h3', 'ins-card-title', article.title),
            makeElement('p', 'ins-dev-description', article.description),
            makeElement('span', 'ins-dev-attribution', attribution),
            makeElement('span', 'ins-card-cta', 'Read preview')
        );
        const hasCover = typeof article.coverImage === 'string' && article.coverImage.startsWith('https://');
        const media = makeElement('div', 'ins-card-media', '');
        const image = document.createElement('img');
        image.alt = '';
        image.loading = 'lazy';
        image.decoding = 'async';
        image.referrerPolicy = 'no-referrer';
        const sources = hasCover
            ? [article.coverImage, './dev-cover?id=' + article.id, feed.dataset.placeholderSrc]
            : [feed.dataset.placeholderSrc];
        const loadCover = () => {
            const source = sources.shift();
            if (source) image.src = source;
            else media.remove();
        };
        image.addEventListener('error', loadCover);
        media.append(image);
        link.append(media);
        loadCover();
        link.append(body);
        card.append(link);
        return card;
    }

    function showBatch(moveFocus = false) {
        const cards = matches.slice(shown, shown + batchSize).map(makeCard);
        results.append(...cards);
        shown += cards.length;
        if (moveFocus) cards[0]?.querySelector('a').focus();
        more.hidden = shown >= matches.length;
        if (matches.length) {
            status.textContent = 'Showing ' + shown + ' of ' + matches.length + ' community articles';
        } else {
            status.textContent = search.value.trim() ? 'No matching articles.' : 'No community articles available.';
        }
    }

    function filter() {
        const terms = search.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
        matches = articles.filter(article => {
            const text = [article.title, article.description, article.author, article.tags, article.topic]
                .join(' ').toLowerCase();
            return terms.every(term => text.includes(term));
        });
        results.replaceChildren();
        shown = 0;
        showBatch();
    }

    async function load() {
        retry.hidden = true;
        status.textContent = 'Loading community articles…';
        try {
            const response = await fetch(feed.dataset.endpoint, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('Feed unavailable');
            const data = await response.json();
            articles = data.articles.filter(article => Number.isSafeInteger(article.id) && article.id > 0 && typeof article.url === 'string' && article.url.startsWith('https://dev.to/'));
            controls.hidden = false;
            filter();
        } catch {
            status.textContent = 'Community articles are temporarily unavailable.';
            retry.hidden = false;
        }
    }

    search.addEventListener('input', filter);
    more.addEventListener('click', () => showBatch(true));
    retry.addEventListener('click', load);
    load();
})();
