{{--
    Guided-tour engine. Lives in <head> so it survives Filament's SPA
    navigation; the host element (filament/tour/host.blade.php) at the end of
    <body> is re-created on each page and resumes any tour in progress from
    localStorage. No external dependencies — Alpine ships with Filament.
--}}
<script>
    // Count in-flight Livewire requests so the tour can wait for idle before changing page.
    document.addEventListener('livewire:init', () => {
        window.__lexLivewireInflight = 0;
        window.Livewire.hook('request', ({ succeed, fail }) => {
            window.__lexLivewireInflight++;
            const done = () => { window.__lexLivewireInflight = Math.max(0, window.__lexLivewireInflight - 1); };
            succeed(done);
            fail(done);
        });
    });

    window.lexTour = function (config) {
        const STORE = 'lexTour';
        const LATER = 'lexTourLater';
        const read = (store, key) => { try { return store.getItem(key); } catch (e) { return null; } };
        const write = (store, key, value) => { try { value === null ? store.removeItem(key) : store.setItem(key, value); } catch (e) {} };
        const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

        return {
            tours: config.tours || {},
            stateUrl: config.stateUrl,
            tour: null,
            index: 0,
            el: null,
            rect: null,
            pos: { center: true },
            busy: false,
            prompt: false,
            token: 0,

            init() {
                let saved = null;
                try { saved = JSON.parse(read(localStorage, STORE)); } catch (e) {}

                if (saved && this.tours[saved.id]) {
                    this.resume(saved.id, saved.index);
                } else if (config.autostart && this.tours.welcome && ! read(sessionStorage, LATER)) {
                    this.prompt = true;
                }

                this._start = (e) => this.start(e.detail);
                this._reflow = () => this.position();
                window.addEventListener('lex-tour-start', this._start);
                window.addEventListener('resize', this._reflow);
                window.addEventListener('scroll', this._reflow, true);
            },

            destroy() {
                window.removeEventListener('lex-tour-start', this._start);
                window.removeEventListener('resize', this._reflow);
                window.removeEventListener('scroll', this._reflow, true);
            },

            // $refs don't reach inside <template x-if>, so find the card in the DOM.
            card() { return this.$root.querySelector('[data-lex-tour-card]'); },

            get step() { return this.tour ? this.tour.steps[this.index] : null; },
            get total() { return this.tour ? this.tour.steps.length : 0; },
            get isLast() { return this.index >= this.total - 1; },

            start(id) {
                this.prompt = false;
                if (! this.tours[id]) return;
                this.tour = this.tours[id];
                this.index = 0;
                this.show();
            },

            resume(id, index) {
                this.tour = this.tours[id];
                this.index = Math.max(0, Math.min(index || 0, this.tour.steps.length - 1));
                this.show();
            },

            samePage(url) {
                if (! url) return true;
                const target = new URL(url, window.location.href);
                const strip = (p) => p.replace(/\/+$/, '');
                return strip(target.pathname) === strip(window.location.pathname);
            },

            persist() {
                write(localStorage, STORE, this.tour ? JSON.stringify({ id: this.tour.id, index: this.index }) : null);
            },

            async show() {
                const step = this.step;
                if (! step) return this.finish();

                const token = ++this.token; // ignore stale async work if the user clicks fast
                this.persist();

                if (! this.samePage(step.url)) {
                    this.el = null;
                    this.rect = null;
                    this.busy = true;
                    // Let in-flight Livewire requests (e.g. a tab we just clicked)
                    // finish first, so their response never lands on a swapped page.
                    await this.livewireIdle(3000);
                    if (token !== this.token) return;
                    // A full page load (not an SPA swap): any Livewire response
                    // still in flight is simply cancelled instead of landing on
                    // a page that no longer has its component.
                    window.location.href = step.url;
                    return; // the new page's host resumes from localStorage
                }

                this.busy = true;

                if (step.click) {
                    const trigger = await this.waitFor(step.click, 3000);
                    if (token !== this.token) return;
                    if (trigger) { trigger.click(); await sleep(500); }
                }

                const el = step.target ? await this.waitFor(step.target, step.click ? 5000 : 2500) : null;
                if (token !== this.token) return;

                this.el = el;

                // On small screens Filament's sidebar is an overlay; close it so
                // it doesn't cover what we're pointing at.
                const sidebar = window.Alpine && Alpine.store('sidebar');
                if (window.innerWidth < 1024 && sidebar && sidebar.isOpen && ! (el && el.closest('.fi-sidebar'))) {
                    sidebar.close();
                    await sleep(250);
                }

                if (el) {
                    // Tall targets (a table, the tabbed section): bring their top
                    // into view so the card can sit over the lower part.
                    const tall = el.getBoundingClientRect().height > window.innerHeight * 0.5;
                    el.style.scrollMarginTop = tall ? '80px' : '';
                    el.scrollIntoView({ block: tall ? 'start' : 'center', inline: 'nearest', behavior: 'smooth' });
                    await sleep(420);
                    if (token !== this.token) return;
                }

                this.busy = false;
                this.position();
                // Measure again once the card is visible (its height is 0 while
                // hidden) and once more after its content has settled.
                this.$nextTick(() => {
                    this.position();
                    const card = this.card();
                    if (card) card.focus({ preventScroll: true });
                    setTimeout(() => token === this.token && this.position(), 80);
                });
            },

            async livewireIdle(ms) {
                const startedAt = Date.now();
                while ((window.__lexLivewireInflight || 0) > 0 && Date.now() - startedAt < ms) await sleep(80);
            },

            visible(selector) {
                let nodes;
                try { nodes = document.querySelectorAll(selector); } catch (e) { return null; }
                for (const node of nodes) {
                    if (node.closest('[data-lex-tour-ui]')) continue;
                    const r = node.getBoundingClientRect();
                    if (r.width > 0 && r.height > 0) return node;
                }
                return null;
            },

            waitFor(selector, ms) {
                return new Promise((resolve) => {
                    const startedAt = Date.now();
                    const tick = () => {
                        const found = this.visible(selector);
                        if (found) return resolve(found);
                        if (Date.now() - startedAt > ms) return resolve(null);
                        setTimeout(tick, 120);
                    };
                    tick();
                });
            },

            position() {
                if (! this.tour || this.busy) return;

                const vw = window.innerWidth;
                const vh = window.innerHeight;

                if (! this.el || ! document.body.contains(this.el)) {
                    this.rect = null;
                    this.pos = { center: true, mobile: vw < 640 };
                    return;
                }

                const r = this.el.getBoundingClientRect();
                const pad = 6;
                this.rect = {
                    top: Math.max(0, r.top - pad),
                    left: Math.max(0, r.left - pad),
                    width: Math.min(vw, r.width + pad * 2),
                    height: Math.min(vh, r.height + pad * 2),
                };

                if (vw < 640) {
                    this.pos = { mobile: true };
                    return;
                }

                const cardW = Math.min(380, vw - 32);
                const cardEl = this.card();
                // Apply the final width before measuring: the card's height depends on it.
                if (cardEl) cardEl.style.width = cardW + 'px';
                const cardH = (cardEl && cardEl.offsetHeight) || 260;
                const gap = 14;
                const clampX = (x) => Math.min(Math.max(16, x), vw - cardW - 16);
                const clampY = (y) => Math.min(Math.max(16, y), vh - cardH - 16);

                let top; let left;
                if (r.bottom + gap + cardH <= vh) {            // below
                    top = r.bottom + gap; left = clampX(r.left + r.width / 2 - cardW / 2);
                } else if (r.top - gap - cardH >= 0) {         // above
                    top = r.top - gap - cardH; left = clampX(r.left + r.width / 2 - cardW / 2);
                } else if (r.right + gap + cardW <= vw) {      // right (e.g. sidebar)
                    top = clampY(r.top); left = r.right + gap;
                } else if (r.left - gap - cardW >= 0) {        // left
                    top = clampY(r.top); left = r.left - gap - cardW;
                } else {                                       // element fills the screen: anchor to the bottom-right
                    this.pos = { bottom: 16, left: vw - cardW - 16, width: cardW };
                    return;
                }

                this.pos = { top, left, width: cardW };
            },

            cardStyle() {
                if (this.pos.mobile) return 'left:12px;right:12px;bottom:12px;';
                if (this.pos.center) return 'left:50%;top:50%;transform:translate(-50%,-50%);width:min(440px,calc(100vw - 32px));';
                if (this.pos.bottom !== undefined) return `bottom:${this.pos.bottom}px;left:${this.pos.left}px;width:${this.pos.width}px;`;
                return `top:${this.pos.top}px;left:${this.pos.left}px;width:${this.pos.width}px;`;
            },

            spotStyle() {
                const r = this.rect;
                // The huge shadow is what dims everything except the spotlight.
                return r
                    ? `top:${r.top}px;left:${r.left}px;width:${r.width}px;height:${r.height}px;box-shadow:0 0 0 9999px rgba(3,7,18,.55);`
                    : 'display:none;';
            },

            next() { if (this.isLast) return this.finish(); this.index++; this.show(); },
            back() { if (this.index === 0) return; this.index--; this.show(); },

            onKey(e) {
                if (! this.tour || this.busy) return;
                if (e.key === 'Escape') { e.preventDefault(); this.skip(); }
                else if (e.key === 'ArrowRight') { e.preventDefault(); this.next(); }
                else if (e.key === 'ArrowLeft') { e.preventDefault(); this.back(); }
            },

            finish() { if (this.tour) this.report(this.tour.id, 'completed'); this.close(); },
            skip() { if (this.tour) this.report(this.tour.id, 'dismissed'); this.close(); },

            close() {
                this.token++;
                this.tour = null;
                this.el = null;
                this.rect = null;
                this.busy = false;
                this.persist();
            },

            later() { this.prompt = false; write(sessionStorage, LATER, '1'); },
            never() { this.prompt = false; this.report('welcome', 'dismissed'); },

            report(id, status) {
                const csrf = document.querySelector('meta[name="csrf-token"]');
                fetch(this.stateUrl.replace('__TOUR__', encodeURIComponent(id)), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf ? csrf.content : '',
                    },
                    body: JSON.stringify({ status }),
                }).catch(() => {});
            },
        };
    };
</script>
