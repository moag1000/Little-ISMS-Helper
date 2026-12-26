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
 *  - Keyboard: ←/→ Schritte, ESC unterbrechen, Tab-Focus-Trap im Popover
 *  - aria-live-Announce bei Step-Wechsel
 *  - prefers-reduced-motion respektieren
 *  - Fortsetzung nach Seitenwechsel (Resume-Blob, 5 Min.); ein neuer Start
 *    beginnt immer bei Schritt 1
 *  - Mobile < 768 px: Sprechblase als Leiste am unteren Rand
 *  - Unterbrechen (ESC, ×, „Später fortsetzen“) merkt sich den Schritt im Browser,
 *    Knöpfe mit resume-Param setzen dort fort. Nur wer den letzten Schritt
 *    erreicht, gilt als eingewiesen (CSRF-POST complete).
 *  - Letzter Schritt: Knopf zur nächsten Aufgabe (`next` aus dem Steps-Endpunkt)
 */
export default class extends Controller {
    static targets = ['resumeButton', 'resumeLabel'];

    static values = {
        stepsUrl: String,
        completeUrl: String,
        csrf: String,
        autoStart: { type: Boolean, default: false },
        storagePrefix: { type: String, default: 'lih.tour.' },
        mobileBreakpoint: { type: Number, default: 768 },
    };

    steps = [];
    nextAction = null;
    currentIndex = 0;
    tourId = null;
    popoverEl = null;
    backdropEl = null;
    highlightEl = null;
    liveRegionEl = null;
    previouslyFocusedElement = null;
    reducedMotion = false;
    renderToken = 0;
    pageSettled = Promise.resolve();

    connect() {
        // Turbo shows a cached copy first and swaps it for the real page: resuming on
        // the copy would use up the resume blob and end the tour with the swap.
        if (document.documentElement.hasAttribute('data-turbo-preview')) return;

        this.reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;

        this.boundHandleKeydown = this.handleKeydown.bind(this);
        this.boundHandleResize = this.handleResize.bind(this);
        this.showPaused();

        // Resume-Check: wenn eine Tour vor einer Turbo-Navigation in localStorage
        // gespeichert wurde, nehmen wir sie auf dieser Seite direkt wieder auf
        // (ohne neuen Fetch — Steps liegen komplett im Resume-Blob).
        if (this.tryResumeAfterNavigation()) {
            return;
        }

        if (this.autoStartValue) {
            this.start({ params: { role: this.extractRoleFromUrl() } });
        }
    }

    tryResumeAfterNavigation() {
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
        this.nextAction = payload.next ?? null;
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

        // Turbo scrolls the new page to the top after connect(): scrolling to the
        // target before that would be undone.
        if (window.Turbo) {
            this.pageSettled = new Promise((resolve) => {
                document.addEventListener('turbo:load', () => {
                    // html has scroll-behavior: smooth, so Turbo's jump to the top is still
                    // running; measured now, a target would look visible and then slide away.
                    window.scrollTo({ top: 0, behavior: 'instant' });
                    resolve();
                }, { once: true });
                window.setTimeout(resolve, 600);
            });
        }

        this.buildUi();
        this.renderCurrentStep();
        return true;
    }

    disconnect() {
        this.cleanup();
    }

    /**
     * What the person sees. On a phone a page with one element that is too wide
     * enlarges window.innerWidth/innerHeight, and with it the box of fixed
     * elements; the document element keeps the size of the screen.
     */
    viewport() {
        const root = document.documentElement;
        return { width: root.clientWidth || window.innerWidth, height: root.clientHeight || window.innerHeight };
    }

    isMobile() {
        return this.viewport().width < this.mobileBreakpointValue;
    }

    extractRoleFromUrl() {
        const match = this.stepsUrlValue.match(/\/tour\/steps\/([a-z_]+)/);
        return match ? match[1] : 'junior';
    }

    async start(event) {
        const role = event?.params?.role ?? this.extractRoleFromUrl();

        try {
            const url = this.stepsUrlValue.replace(/\/[a-z_]+$/, `/${role}`);
            const response = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            const data = await response.json();
            this.steps = data.steps ?? [];
            this.nextAction = data.next ?? null;
            this.tourId = data.tour_id;
        } catch (error) {
            console.error('[guided-tour] Failed to load steps:', error);
            return;
        }

        if (this.steps.length === 0) return;

        // A start begins at step 1, except from a "continue" button (resume param)
        // while this tour is paused. The step is looked up by id: the list may have changed.
        const paused = event?.params?.resume ? this.readPaused() : null;
        this.currentIndex = paused?.tour_id === this.tourId
            ? Math.max(0, this.steps.findIndex((step) => step.id === paused.step_id))
            : 0;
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

    pausedKey() {
        return this.storagePrefixValue + 'paused';
    }

    /** @returns {{tour_id: string, step_id: string, step: number, total: number}|null} */
    readPaused() {
        try {
            const paused = JSON.parse(localStorage.getItem(this.pausedKey()) ?? 'null');
            return paused?.tour_id && paused?.step_id ? paused : null;
        } catch (e) {
            return null;
        }
    }

    /**
     * Offer to continue a paused tour: a resume button without a role (user menu)
     * is shown and gets the paused tour, one with a role (banner) gets the
     * "continue" label when it is the paused tour.
     */
    showPaused() {
        const paused = this.readPaused();
        this.resumeButtonTargets.forEach((button) => {
            const generic = 'guidedTourGeneric' in button.dataset;
            const matches = paused !== null
                && (generic || button.dataset.guidedTourRoleParam === paused.tour_id);
            if (generic) {
                button.hidden = !matches;
                if (matches) button.dataset.guidedTourRoleParam = paused.tour_id;
            }
            const label = this.resumeLabelTargets.find((el) => button.contains(el));
            if (!label) return;
            label.dataset.startLabel ??= label.textContent.trim();
            label.textContent = matches
                ? faT('guided_tour.resume', { '%step%': paused.step, '%total%': paused.total })
                : label.dataset.startLabel;
        });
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
        // "a, b" is an order of preference, not document order.
        for (const candidate of selector.split(',')) {
            let elements;
            try {
                elements = document.querySelectorAll(candidate);
            } catch (e) {
                continue;
            }
            for (const el of elements) {
                const rect = el.getBoundingClientRect();
                // A closed off-canvas menu has a box, but beside the page.
                if (rect.width > 0 && rect.height > 0 && rect.right > 0 && rect.left < this.viewport().width) return el;
            }
        }
        return null;
    }

    /** After a Turbo visit the target may render a moment later: wait up to 1.5 s. */
    waitForTarget(selector, token) {
        if (!selector) return Promise.resolve(null);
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
                    next: this.nextAction,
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
        this.pageSettled.then(() => this.waitForTarget(step.target, token)).then((targetEl) => {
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

        const far = Math.abs(targetEl.getBoundingClientRect().top) > this.viewport().height * 1.5;
        if (this.reducedMotion || far) {
            // Instant: no animation wanted, or it would take seconds with the card already up.
            targetEl.scrollIntoView({ behavior: 'instant', block: this.scrollBlock(targetEl) });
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

        targetEl.scrollIntoView({ behavior: 'smooth', block: this.scrollBlock(targetEl) });
    }

    /** Height the target has to itself: on a phone the step card covers the lower half. */
    visibleHeight() {
        const { height } = this.viewport();
        return this.isMobile() ? height / 2 : height;
    }

    isTall(el) {
        return el.getBoundingClientRect().height > this.visibleHeight() * 0.6;
    }

    /** Phones and tall targets: beginning at the top, below the sticky header. */
    scrollBlock(el) {
        if (!this.isMobile() && !this.isTall(el)) return 'center';
        el.style.scrollMarginTop = '6rem';
        return 'start';
    }

    /** Its centre is visible; of a tall target its beginning, in the upper half. */
    isElementInViewport(el) {
        const rect = el.getBoundingClientRect();
        const vw = this.viewport().width;
        const cx = rect.left + rect.width / 2;
        const tall = this.isTall(el);
        const y = tall ? rect.top : rect.top + rect.height / 2;
        return cx >= 0 && cx <= vw && y >= 0 && y <= this.visibleHeight() / (tall ? 2 : 1);
    }

    renderStepContent(targetEl, step) {
        const isLast = this.currentIndex === this.steps.length - 1;
        const primary = !isLast
            ? { action: 'next', label: `${this.translations('next')} →` }
            : (this.nextAction
                ? { action: 'finish-next', label: `${this.nextAction.label} →` }
                : { action: 'finish', label: this.translations('finish') });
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
                ${isLast && !this.nextAction ? '<span></span>' : `
                <button type="button" class="fa-cyber-btn fa-cyber-btn--ghost fa-cyber-btn--sm"
                        data-guided-tour-action="${isLast ? 'finish' : 'pause'}">
                    ${this.escapeHtml(this.translations(isLast ? 'finish' : 'pause'))}
                </button>`}
                <div class="guided-tour-nav">
                    <button type="button" class="fa-cyber-btn fa-cyber-btn--ghost fa-cyber-btn--sm"
                            data-guided-tour-action="prev"
                            ${this.currentIndex === 0 ? 'disabled' : ''}>
                        ← ${this.escapeHtml(this.translations('previous'))}
                    </button>
                    <button type="button" class="fa-cyber-btn fa-cyber-btn--primary fa-cyber-btn--sm"
                            data-guided-tour-primary
                            data-guided-tour-action="${primary.action}">
                        ${this.escapeHtml(primary.label)}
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
                    case 'finish-next': this.finish(this.nextAction?.url); break;
                    case 'pause':
                    case 'close': this.leave(); break;
                }
            });
        });

        // Focus the way forward: with the focus on ×, Enter would leave the tour.
        this.popoverEl.querySelector('[data-guided-tour-primary]')?.focus({ preventScroll: true });

        // Announce to screen readers
        this.liveRegionEl.textContent = `${progress} — ${step.title}`;
    }

    positionHighlight(targetEl) {
        // The highlight dims everything around the target; the backdrop would dim the target too.
        this.backdropEl.classList.toggle('guided-tour-backdrop--clear', Boolean(targetEl));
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

    /**
     * Beside the target and always inside the viewport: the wanted side first,
     * then any side with room; a target that fills the screen leaves the lower
     * right corner. Viewport coordinates (position: fixed), so the buttons stay
     * reachable while the page scrolls. Phones: a sheet at the bottom (CSS).
     */
    positionPopover(targetEl, placement = 'center') {
        const popover = this.popoverEl;
        popover.style.top = popover.style.left = popover.style.transform = '';
        popover.style.right = popover.style.bottom = '';
        const view = this.viewport();
        if (this.isMobile()) {
            // A page wider than the screen: keep the sheet on the screen, not at the end of the page box.
            if (window.innerWidth > view.width + 20) {
                popover.style.right = `${window.innerWidth - view.width}px`;
                popover.style.bottom = `${window.innerHeight - view.height}px`;
            }
            return;
        }

        if (!targetEl) {
            popover.style.top = '50%';
            popover.style.left = '50%';
            popover.style.transform = 'translate(-50%, -50%)';
            return;
        }

        const rect = targetEl.getBoundingClientRect();
        const gap = 16;
        const margin = 8;
        const maxTop = Math.max(margin, view.height - popover.offsetHeight - margin);
        const maxLeft = Math.max(margin, view.width - popover.offsetWidth - margin);
        const clamp = (value, max) => Math.min(Math.max(value, margin), max);
        const room = (value, max) => value >= margin && value <= max;

        const top = { bottom: rect.bottom + gap, top: rect.top - gap - popover.offsetHeight };
        const left = { right: rect.right + gap, left: rect.left - gap - popover.offsetWidth };
        const side = [placement, 'bottom', 'top', 'right', 'left']
            .find((name) => (name in top && room(top[name], maxTop)) || (name in left && room(left[name], maxLeft)));

        const spot = side === undefined
            ? { top: maxTop, left: maxLeft }
            : { top: top[side] ?? clamp(rect.top, maxTop), left: left[side] ?? clamp(rect.left, maxLeft) };
        popover.style.top = `${spot.top}px`;
        popover.style.left = `${spot.left}px`;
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

    /** Esc, × and "continue later". On the last step everything was shown: that is the end. */
    leave() {
        if (this.currentIndex >= this.steps.length - 1) {
            this.finish();
            return;
        }
        this.pause();
    }

    pause() {
        const step = this.steps[this.currentIndex];
        try {
            localStorage.setItem(this.pausedKey(), JSON.stringify({
                tour_id: this.tourId,
                step_id: step.id,
                step: this.currentIndex + 1,
                total: this.steps.length,
            }));
        } catch (e) { /* quota */ }
        this.renderToken++;
        localStorage.removeItem(this.resumeKey());
        this.cleanup();
        this.showPaused();
        window.faToast?.(faT('guided_tour.paused'), 'info');
    }

    /** @param {string} [continueAt] page of the next task, opened once the tour is recorded */
    async finish(continueAt) {
        const tourId = this.tourId;
        this.renderToken++;
        localStorage.removeItem(this.resumeKey());
        if (this.readPaused()?.tour_id === tourId) localStorage.removeItem(this.pausedKey());
        this.cleanup();
        this.showPaused();

        if (!tourId) return;

        // UI already closed; a failed POST must not keep anybody from the next task.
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

        if (continueAt) {
            if (window.Turbo && typeof window.Turbo.visit === 'function') {
                window.Turbo.visit(continueAt);
            } else {
                window.location.href = continueAt;
            }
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
                this.leave();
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

    translations(key) {
        // Labels come from translations/ui.*.yaml (ui.js.guided_tour.*).
        const fallback = {
            next: () => faT('guided_tour.next'),
            previous: () => faT('guided_tour.previous'),
            finish: () => faT('guided_tour.finish'),
            pause: () => faT('guided_tour.pause'),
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
