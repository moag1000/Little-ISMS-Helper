import { Controller } from '@hotwired/stimulus';
import { faT } from '../js/fa-i18n.js';

/**
 * Guided Tour Controller.
 *
 * Kein externes Library-Dep — eigener Stimulus-Controller für volle
 * Kontrolle über Styling, A11y, Turbo-Integration.
 *
 * Usage in Template (typischerweise einmal in base.html.twig gemountet):
 *
 *     <div data-controller="guided-tour"
 *          data-guided-tour-steps-url-value="{{ path('app_guided_tour_steps', {role: active_role}) }}"
 *          data-guided-tour-complete-url-value="{{ path('app_guided_tour_complete', {role: active_role}) }}"
 *          data-guided-tour-csrf-value="{{ csrf_token('guided_tour_complete') }}"
 *          data-guided-tour-auto-start-value="false">
 *     </div>
 *
 * Action-Trigger (z. B. Banner-Button, Menü-Link):
 *
 *     <button data-action="click->guided-tour#start"
 *             data-guided-tour-role-param="junior">Start Tour</button>
 *
 * Features:
 *  - Schritt-Popover mit Backdrop, Highlight-Overlay
 *  - Keyboard: ←/→ Schritte, ESC beenden, Tab-Focus-Trap im Popover
 *  - aria-live-Announce bei Step-Wechsel
 *  - prefers-reduced-motion respektieren
 *  - Fortsetzung nach Seitenwechsel (Resume-Blob, 5 Min.); ein neuer Start
 *    beginnt immer bei Schritt 1
 *  - Mobile < 768 px: Fallback-Info statt Tour
 *  - Markiert bei Ende via CSRF-POST als completed
 */
export default class extends Controller {
    static values = {
        stepsUrl: String,
        completeUrl: String,
        csrf: String,
        autoStart: { type: Boolean, default: false },
        storagePrefix: { type: String, default: 'lih.tour.' },
        mobileBreakpoint: { type: Number, default: 768 },
    };

    steps = [];
    currentIndex = 0;
    tourId = null;
    popoverEl = null;
    backdropEl = null;
    highlightEl = null;
    liveRegionEl = null;
    previouslyFocusedElement = null;
    reducedMotion = false;
    renderToken = 0;

    connect() {
        this.reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;

        this.boundHandleKeydown = this.handleKeydown.bind(this);
        this.boundHandleResize = this.handleResize.bind(this);

        // Resume-Check: wenn eine Tour vor einer Turbo-Navigation in localStorage
        // gespeichert wurde, nehmen wir sie auf dieser Seite direkt wieder auf
        // (ohne neuen Fetch — Steps liegen komplett im Resume-Blob).
        if (this.tryResumeAfterNavigation()) {
            return;
        }

        if (this.autoStartValue && !this.isMobile()) {
            this.start({ params: { role: this.extractRoleFromUrl() } });
        }
    }

    tryResumeAfterNavigation() {
        if (this.isMobile()) return false;
        const key = this.resumeKey();
        const raw = localStorage.getItem(key);
        if (!raw) return false;
        let payload;
        try {
            payload = JSON.parse(raw);
        } catch (e) {
            localStorage.removeItem(key);
            return false;
        }
        // Resume-Blob nur kurzzeitig gültig (5 Minuten) damit verwaiste
        // Blobs keine unerwartete Tour auf späteren Seiten triggern.
        if (!payload?.steps || !Array.isArray(payload.steps) || (Date.now() - (payload.at ?? 0)) > 5 * 60 * 1000) {
            localStorage.removeItem(key);
            return false;
        }
        localStorage.removeItem(key);

        this.steps = payload.steps;
        this.currentIndex = Math.min(payload.index ?? 0, this.steps.length - 1);
        this.tourId = payload.tour_id ?? this.extractRoleFromUrl();

        // The blob was written while opening this step's page. Ending up anywhere
        // else means the page did not open (no access, redirect): leave that step
        // out for good. Visiting it again would send every page back there.
        if (this.steps[this.currentIndex]?.url && !this.isOnStepPage(this.steps[this.currentIndex].url)) {
            this.steps.splice(this.currentIndex, 1);
            if (this.steps.length === 0) return false;
            this.currentIndex = Math.min(this.currentIndex, this.steps.length - 1);
        }

        this.previouslyFocusedElement = document.activeElement;
        document.addEventListener('keydown', this.boundHandleKeydown);
        window.addEventListener('resize', this.boundHandleResize);

        this.buildUi();
        this.renderCurrentStep();
        return true;
    }

    disconnect() {
        this.cleanup();
    }

    isMobile() {
        return window.innerWidth < this.mobileBreakpointValue;
    }

    extractRoleFromUrl() {
        const match = this.stepsUrlValue.match(/\/tour\/steps\/([a-z_]+)/);
        return match ? match[1] : 'junior';
    }

    async start(event) {
        const role = event?.params?.role ?? this.extractRoleFromUrl();

        if (this.isMobile()) {
            this.showMobileHint();
            return;
        }

        try {
            const url = this.stepsUrlValue.replace(/\/[a-z_]+$/, `/${role}`);
            const response = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            const data = await response.json();
            this.steps = data.steps ?? [];
            this.tourId = data.tour_id;
        } catch (error) {
            console.error('[guided-tour] Failed to load steps:', error);
            return;
        }

        if (this.steps.length === 0) return;

        // A fresh start always begins at step 1. Only the resume blob written
        // before a page change (tryResumeAfterNavigation) continues mid-tour.
        this.currentIndex = 0;
        localStorage.removeItem(this.resumeKey());

        this.previouslyFocusedElement = document.activeElement;
        document.addEventListener('keydown', this.boundHandleKeydown);
        window.addEventListener('resize', this.boundHandleResize);

        this.buildUi();
        this.renderCurrentStep();
    }

    resumeKey() {
        return this.storagePrefixValue + 'resume';
    }

    /** True when the browser already shows the step's page (path and, if the step names one, query). */
    isOnStepPage(stepUrl) {
        try {
            const target = new URL(stepUrl, window.location.origin);
            return target.pathname === window.location.pathname
                && (target.search === '' || target.search === window.location.search);
        } catch (e) {
            return true;
        }
    }

    /**
     * First *visible* match of the selector list (an element inside a closed
     * <details> or a hidden tab has no box and would put the highlight at 0/0).
     */
    findTarget(selector) {
        if (!selector) return null;
        let candidates;
        try {
            candidates = document.querySelectorAll(selector);
        } catch (e) {
            return null;
        }
        for (const el of candidates) {
            const rect = el.getBoundingClientRect();
            if (rect.width > 0 && rect.height > 0) return el;
        }
        return null;
    }

    /** After a Turbo visit the target may render a moment later: wait up to 1.5 s. */
    waitForTarget(selector, token) {
        return new Promise((resolve) => {
            const started = Date.now();
            const poll = () => {
                const el = this.findTarget(selector);
                if (el || token !== this.renderToken || Date.now() - started > 1500) {
                    resolve(el);
                    return;
                }
                window.setTimeout(poll, 100);
            };
            poll();
        });
    }

    buildUi() {
        // Backdrop
        this.backdropEl = document.createElement('div');
        this.backdropEl.className = 'guided-tour-backdrop';
        this.backdropEl.setAttribute('aria-hidden', 'true');
        document.body.appendChild(this.backdropEl);

        // Highlight (cut-out around target)
        this.highlightEl = document.createElement('div');
        this.highlightEl.className = 'guided-tour-highlight';
        this.highlightEl.setAttribute('aria-hidden', 'true');
        document.body.appendChild(this.highlightEl);

        // Popover (the step card)
        this.popoverEl = document.createElement('div');
        this.popoverEl.className = 'guided-tour-popover';
        this.popoverEl.setAttribute('role', 'dialog');
        this.popoverEl.setAttribute('aria-modal', 'true');
        this.popoverEl.setAttribute('aria-labelledby', 'guided-tour-title');
        this.popoverEl.setAttribute('aria-describedby', 'guided-tour-body');
        document.body.appendChild(this.popoverEl);

        // Live region for screen reader announcements on step change
        this.liveRegionEl = document.createElement('div');
        this.liveRegionEl.className = 'visually-hidden';
        this.liveRegionEl.setAttribute('aria-live', 'polite');
        this.liveRegionEl.setAttribute('role', 'status');
        document.body.appendChild(this.liveRegionEl);
    }

    renderCurrentStep() {
        const step = this.steps[this.currentIndex];
        if (!step) return;

        // FairyAurora: Seite navigieren wenn Step eine eigene URL hat und
        // wir gerade nicht schon dort sind. Erlaubt dass die Tour durch
        // mehrere Seiten führt und die besprochene Ansicht im Hintergrund zeigt.
        if (step.url && !this.isOnStepPage(step.url)) {
            // Save tour state vor Navigation damit wir im resume-check
            // auf der neuen Seite weiter machen können.
            try {
                localStorage.setItem(this.resumeKey(), JSON.stringify({
                    index: this.currentIndex,
                    steps: this.steps,
                    tour_id: this.tourId,
                    at: Date.now(),
                }));
            } catch (e) { /* quota */ }

            if (window.Turbo && typeof window.Turbo.visit === 'function') {
                window.Turbo.visit(step.url);
            } else {
                window.location.href = step.url;
            }
            return;
        }

        // Auto-scroll to target FIRST so positionHighlight + positionPopover
        // can use the post-scroll getBoundingClientRect values.
        // scrollIntoView fires synchronously for behavior:'auto'; for
        // behavior:'smooth' we wait via scrollend (with a safety timeout fallback)
        // before positioning the overlay elements.
        const token = ++this.renderToken;
        this.waitForTarget(step.target, token).then((targetEl) => {
            if (token !== this.renderToken || !this.popoverEl) return;
            this.scrollToTargetThenRender(targetEl, step);
        });
    }

    /**
     * Scrolls the target element into the viewport (respecting prefers-reduced-motion),
     * then renders the popover and highlight in their correct post-scroll positions.
     *
     * Scroll-order matters: getBoundingClientRect() returns viewport-relative coords.
     * If we call positionHighlight before scrolling, the coords are stale and the
     * highlight/popover drift off-target. Scroll first, position after.
     *
     * @param {Element|null} targetEl
     * @param {Object} step
     */
    scrollToTargetThenRender(targetEl, step) {
        if (!targetEl) {
            // No target — just render centered popover immediately
            this.renderStepContent(targetEl, step);
            return;
        }

        const isInViewport = this.isElementInViewport(targetEl);
        if (isInViewport) {
            // Already visible — render right away, no scroll needed
            this.renderStepContent(targetEl, step);
            return;
        }

        if (this.reducedMotion) {
            // Instant scroll (no animation) — synchronous, safe to position right after
            targetEl.scrollIntoView({ block: 'center' });
            this.renderStepContent(targetEl, step);
            return;
        }

        // Smooth scroll: wait for scroll to finish before positioning.
        // 'scrollend' is the modern API (Chrome 111+, Firefox 109+).
        // For older browsers: 500 ms safety timeout covers the gap.
        let settled = false;
        const settle = () => {
            if (settled) return;
            settled = true;
            window.removeEventListener('scrollend', settle);
            this.renderStepContent(targetEl, step);
        };
        const timeout = window.setTimeout(settle, 600);
        window.addEventListener('scrollend', () => {
            window.clearTimeout(timeout);
            settle();
        }, { once: true });

        targetEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    /**
     * Returns true when at least 50% of the element's bounding box is within
     * the current viewport (horizontally and vertically).
     */
    isElementInViewport(el) {
        const rect = el.getBoundingClientRect();
        const vw = window.innerWidth || document.documentElement.clientWidth;
        const vh = window.innerHeight || document.documentElement.clientHeight;
        // Centre of element must be inside viewport
        const cx = rect.left + rect.width / 2;
        const cy = rect.top + rect.height / 2;
        return cx >= 0 && cx <= vw && cy >= 0 && cy <= vh;
    }

    renderStepContent(targetEl, step) {
        const isLast = this.currentIndex === this.steps.length - 1;
        const progress = `${this.currentIndex + 1} / ${this.steps.length}`;

        this.popoverEl.innerHTML = `
            <div class="guided-tour-popover-header">
                <span class="guided-tour-progress">${progress}</span>
                <button type="button" class="guided-tour-close" aria-label="${this.escapeHtml(faT('close'))}"
                        data-guided-tour-action="close">&times;</button>
            </div>
            <h3 id="guided-tour-title" class="guided-tour-title">
                ${step.icon ? `<i class="fa-icon fa-icon--${this.escapeHtml(this.normalizeIcon(step.icon))}" aria-hidden="true"></i> ` : ''}${this.escapeHtml(step.title)}
            </h3>
            <div id="guided-tour-body" class="guided-tour-body">${this.escapeHtml(step.body)}</div>
            <div class="guided-tour-footer">
                <button type="button" class="fa-cyber-btn fa-cyber-btn--ghost fa-cyber-btn--sm"
                        data-guided-tour-action="skip">
                    ${this.escapeHtml(this.translations('skip'))}
                </button>
                <div class="guided-tour-nav">
                    <button type="button" class="fa-cyber-btn fa-cyber-btn--ghost fa-cyber-btn--sm"
                            data-guided-tour-action="prev"
                            ${this.currentIndex === 0 ? 'disabled' : ''}>
                        ← ${this.escapeHtml(this.translations('previous'))}
                    </button>
                    <button type="button" class="fa-cyber-btn fa-cyber-btn--primary fa-cyber-btn--sm"
                            data-guided-tour-action="${isLast ? 'finish' : 'next'}">
                        ${isLast ? this.escapeHtml(this.translations('finish')) : this.escapeHtml(this.translations('next')) + ' →'}
                    </button>
                </div>
            </div>
        `;

        // Position only now: placement 'top' needs the filled popover's height.
        this.positionHighlight(targetEl);
        this.positionPopover(targetEl, step.placement);

        // Wire up clicks via delegation (per-popover)
        this.popoverEl.querySelectorAll('[data-guided-tour-action]').forEach((el) => {
            el.addEventListener('click', (e) => {
                const action = e.currentTarget.dataset.guidedTourAction;
                switch (action) {
                    case 'next': this.next(); break;
                    case 'prev': this.previous(); break;
                    case 'finish': this.finish(); break;
                    case 'skip': this.finish(); break;
                    case 'close': this.finish(); break;
                }
            });
        });

        // Focus trap — first focusable in popover
        const firstBtn = this.popoverEl.querySelector('button:not([disabled])');
        firstBtn?.focus();

        // Announce to screen readers
        this.liveRegionEl.textContent = `${progress} — ${step.title}`;
    }

    positionHighlight(targetEl) {
        if (!targetEl) {
            this.highlightEl.style.display = 'none';
            return;
        }
        // scrollIntoView has already been called by scrollToTargetThenRender()
        // before this method — getBoundingClientRect() now reflects the
        // post-scroll viewport position, so highlight is placed correctly.
        const rect = targetEl.getBoundingClientRect();
        const padding = 6;
        this.highlightEl.style.display = 'block';
        this.highlightEl.style.top = `${rect.top - padding + window.scrollY}px`;
        this.highlightEl.style.left = `${rect.left - padding + window.scrollX}px`;
        this.highlightEl.style.width = `${rect.width + padding * 2}px`;
        this.highlightEl.style.height = `${rect.height + padding * 2}px`;
    }

    positionPopover(targetEl, placement = 'center') {
        const popover = this.popoverEl;
        if (!targetEl || placement === 'center') {
            // Center viewport
            popover.style.top = '50%';
            popover.style.left = '50%';
            popover.style.transform = 'translate(-50%, -50%)';
            return;
        }

        popover.style.transform = 'none';
        const rect = targetEl.getBoundingClientRect();
        const gap = 16;

        switch (placement) {
            case 'bottom':
                popover.style.top = `${rect.bottom + gap + window.scrollY}px`;
                popover.style.left = `${rect.left + window.scrollX}px`;
                break;
            case 'top':
                popover.style.top = `${rect.top - gap - popover.offsetHeight + window.scrollY}px`;
                popover.style.left = `${rect.left + window.scrollX}px`;
                break;
            case 'right':
                popover.style.top = `${rect.top + window.scrollY}px`;
                popover.style.left = `${rect.right + gap + window.scrollX}px`;
                break;
            case 'left':
                popover.style.top = `${rect.top + window.scrollY}px`;
                popover.style.left = `${rect.left - gap - popover.offsetWidth + window.scrollX}px`;
                break;
            default:
                popover.style.top = '50%';
                popover.style.left = '50%';
                popover.style.transform = 'translate(-50%, -50%)';
        }
    }

    next() {
        if (this.currentIndex < this.steps.length - 1) {
            this.currentIndex++;
            this.renderCurrentStep();
        }
    }

    previous() {
        if (this.currentIndex > 0) {
            this.currentIndex--;
            this.renderCurrentStep();
        }
    }

    async finish() {
        const tourId = this.tourId;
        this.renderToken++;
        localStorage.removeItem(this.resumeKey());
        this.cleanup();

        if (!tourId) return;

        // POST completion (fire-and-forget — UI already closed)
        try {
            const formData = new FormData();
            formData.append('_token', this.csrfValue);
            await fetch(this.completeUrlValue.replace(/\/[a-z_]+$/, `/${tourId}`), {
                method: 'POST',
                body: formData,
                headers: { 'X-CSRF-Token': this.csrfValue },
            });
        } catch (error) {
            console.warn('[guided-tour] Failed to mark complete:', error);
        }
    }

    cleanup() {
        document.removeEventListener('keydown', this.boundHandleKeydown);
        window.removeEventListener('resize', this.boundHandleResize);
        this.backdropEl?.remove();
        this.highlightEl?.remove();
        this.popoverEl?.remove();
        this.liveRegionEl?.remove();
        this.backdropEl = this.highlightEl = this.popoverEl = this.liveRegionEl = null;
        if (this.previouslyFocusedElement?.focus) {
            this.previouslyFocusedElement.focus();
        }
    }

    handleKeydown(event) {
        if (!this.popoverEl) return;
        switch (event.key) {
            case 'Escape':
                event.preventDefault();
                this.finish();
                break;
            case 'ArrowRight':
                event.preventDefault();
                this.next();
                break;
            case 'ArrowLeft':
                event.preventDefault();
                this.previous();
                break;
            case 'Tab':
                this.trapFocus(event);
                break;
        }
    }

    handleResize() {
        if (!this.popoverEl) return;
        if (this.isMobile()) {
            this.finish();
            this.showMobileHint();
            return;
        }
        const step = this.steps[this.currentIndex];
        const targetEl = this.findTarget(step?.target);
        this.positionHighlight(targetEl);
        this.positionPopover(targetEl, step?.placement ?? 'center');
    }

    trapFocus(event) {
        const focusable = Array.from(
            this.popoverEl.querySelectorAll('button:not([disabled]), a[href], [tabindex]:not([tabindex="-1"])')
        );
        if (focusable.length === 0) return;
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    }

    showMobileHint() {
        const existing = document.querySelector('.guided-tour-mobile-hint');
        if (existing) return;
        const hint = document.createElement('div');
        hint.className = 'guided-tour-mobile-hint fa-alert fa-alert--info';
        hint.setAttribute('role', 'status');
        hint.innerHTML = `
            <i class="fa-icon fa-icon--status-info fa-alert__icon" aria-hidden="true"></i>
            <div class="fa-alert__body">
                <div class="fa-alert__title">${this.escapeHtml(this.translations('mobile_title'))}</div>
                <p class="fa-alert__message">${this.escapeHtml(this.translations('mobile_body'))}</p>
            </div>
            <button type="button" class="fa-alert__close" aria-label="${this.escapeHtml(faT('close'))}">
                <i class="fa-icon fa-icon--ui-close" aria-hidden="true"></i>
            </button>
        `;
        hint.querySelector('.fa-alert__close').addEventListener('click', () => hint.remove());
        document.body.appendChild(hint);
    }

    translations(key) {
        // Labels come from translations/ui.*.yaml (ui.js.guided_tour.*).
        const fallback = {
            next: () => faT('guided_tour.next'),
            previous: () => faT('guided_tour.previous'),
            finish: () => faT('guided_tour.finish'),
            skip: () => faT('guided_tour.skip'),
            mobile_title: () => faT('guided_tour.mobile_title'),
            mobile_body: () => faT('guided_tour.mobile_body'),
        }[key];
        return fallback ? fallback() : key;
    }

    escapeHtml(str) {
        if (str == null) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    /**
     * Normalize legacy Bootstrap-Icon names (e.g. "bi-stars") to Aurora
     * fa-icon names so the rendered <i> matches a class in
     * assets/styles/fairy-aurora-icons.css. Server-side data from
     * GuidedTourService still uses `bi-*` strings — this keeps that data
     * working without a backfill migration.
     */
    normalizeIcon(raw) {
        if (!raw) return 'ui-info';
        const stripped = raw.startsWith('bi-') ? raw.slice(3) : raw;
        const aliases = {
            'building-shield': 'nav-building-shield',
            'person-badge': 'role',
            'life-preserver': 'recovery',
            'stars': 'ui-stars',
            'grid-3x3-gap': 'nav-grid',
            'grid-3x3': 'nav-grid',
            'speedometer2': 'nav-dashboard',
            'bridge': 'nav-target',
            'command': 'ui-magic',
            'box-seam': 'nav-boxes',
            'keyboard': 'ui-key',
            'diagram-3': 'nav-workflow',
            'diagram-2': 'nav-workflow',
            'recycle': 'util-refresh',
            'check2-circle': 'status-ok',
            'shield-lock': 'nav-shield-lock',
            'file-earmark-slides': 'nav-file-pdf',
            'heart-pulse': 'nav-heart-pulse',
            'clipboard-check': 'nav-clipboard-check',
            'exclamation-triangle': 'status-warning',
            'exclamation-diamond': 'status-warning',
            'journal-text': 'nav-journal-text',
            'search': 'ui-search',
            'file-earmark-text': 'nav-file-earmark-text',
            'table': 'nav-grid',
            'shield-exclamation': 'nav-shield-alert',
            'graph-up-arrow': 'nav-bar-chart',
            'robot': 'nav-robot',
            'magic': 'nav-magic',
            'book': 'nav-book',
        };
        return aliases[stripped] || stripped;
    }
}
