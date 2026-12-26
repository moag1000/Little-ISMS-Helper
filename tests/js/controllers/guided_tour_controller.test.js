import { describe, it, expect, afterEach, vi } from 'vitest';
import Controller from '../../../assets/controllers/guided_tour_controller.js';
import { mount, stopAll, tick } from '../support/mount.js';

const FIXTURE = `<div data-controller="guided-tour"
    data-guided-tour-steps-url-value="/de/tour/steps/junior"
    data-guided-tour-complete-url-value="/de/tour/complete/junior"></div>`;

function box(el, width, height) {
    el.getBoundingClientRect = () => ({ top: 10, left: 10, right: 10 + width, bottom: 10 + height, width, height });
}

describe('guided-tour controller', () => {
    afterEach(async () => {
        // Disconnect first: a stopped application leaves the key listener of an open tour behind.
        document.body.innerHTML = '';
        await tick();
        stopAll();
        localStorage.clear();
        vi.restoreAllMocks();
    });

    it('findTarget takes the first visible match, not the first match', async () => {
        const { controller } = await mount('guided-tour', Controller, FIXTURE);
        document.body.insertAdjacentHTML('beforeend',
            '<div class="t" id="hidden"></div><div class="t" id="shown"></div>');
        box(document.getElementById('hidden'), 0, 0);
        box(document.getElementById('shown'), 100, 20);

        expect(controller.findTarget('.t').id).toBe('shown');
        expect(controller.findTarget('.missing')).toBeNull();
        expect(controller.findTarget(null)).toBeNull();
        expect(controller.findTarget('][')).toBeNull();
    });

    it('isOnStepPage compares the query only when the step names one', async () => {
        const { controller } = await mount('guided-tour', Controller, FIXTURE);
        window.history.pushState({}, '', '/de/control/?status=not_started&x=1');

        expect(controller.isOnStepPage('/de/control/')).toBe(true);
        expect(controller.isOnStepPage('/de/control/?status=not_started&x=1')).toBe(true);
        expect(controller.isOnStepPage('/de/control/?status=other')).toBe(false);
        expect(controller.isOnStepPage('/de/asset/')).toBe(false);
    });

    it('a fresh start begins at step 1 even when an old step index is stored', async () => {
        localStorage.setItem('lih.tour.junior.step', '3');
        localStorage.setItem('lih.tour.resume', JSON.stringify({ index: 2, steps: [], at: Date.now() }));
        const steps = [1, 2, 3, 4].map((n) => ({ id: `s${n}`, title: `T${n}`, body: 'b', target: null, url: null, placement: 'center' }));
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: true, json: async () => ({ tour_id: 'junior', steps }) }));
        const { controller } = await mount('guided-tour', Controller, FIXTURE);

        await controller.start({ params: { role: 'junior' } });

        expect(controller.currentIndex).toBe(0);
        expect(localStorage.getItem('lih.tour.resume')).toBeNull();
    });

    it('the popover is positioned after its content is filled (top placement needs the height)', async () => {
        const { controller } = await mount('guided-tour', Controller, FIXTURE);
        controller.steps = [{ id: 'a', title: 'T', body: 'b', target: null, url: null, placement: 'top' }];
        controller.buildUi();
        const order = [];
        vi.spyOn(controller, 'positionPopover').mockImplementation(() => order.push(controller.popoverEl.innerHTML !== '' ? 'filled' : 'empty'));

        const el = document.createElement('div');
        controller.renderStepContent(el, controller.steps[0]);

        expect(order).toEqual(['filled']);
    });

    it('a step whose page does not open is left out instead of visited again (#1536)', async () => {
        const visit = vi.fn();
        window.Turbo = { visit };
        const step = (id, url) => ({ id, title: id, body: 'b', target: null, url, placement: 'center' });
        localStorage.setItem('lih.tour.resume', JSON.stringify({
            index: 1, tour_id: 'auditor', at: Date.now(),
            steps: [step('documents', '/de/document'), step('audit-log', '/de/admin/audit-log'), step('package', '/de/certification-bundle')],
        }));
        window.history.pushState({}, '', '/de/my-day');

        const { controller } = await mount('guided-tour', Controller, FIXTURE);

        expect(controller.steps.map((s) => s.id)).toEqual(['documents', 'package']);
        expect(visit.mock.calls).toEqual([['/de/certification-bundle']]);
        delete window.Turbo;
    });

    it('resumes on the page of the step it was opening', async () => {
        const step = { id: 'documents', title: 'T', body: 'b', target: null, url: '/de/document', placement: 'center' };
        localStorage.setItem('lih.tour.resume', JSON.stringify({ index: 0, tour_id: 'auditor', at: Date.now(), steps: [step] }));
        window.history.pushState({}, '', '/de/document');

        const { controller } = await mount('guided-tour', Controller, FIXTURE);

        expect(controller.steps).toHaveLength(1);
        expect(controller.popoverEl).not.toBeNull();
    });

    const plain = (n) => ({ id: `s${n}`, title: `T${n}`, body: 'b', target: null, url: null, placement: 'center' });
    const serve = (steps, next = null) => {
        const fetch = vi.fn().mockResolvedValue({ ok: true, json: async () => ({ tour_id: 'junior', steps, next }) });
        vi.stubGlobal('fetch', fetch);
        return () => fetch.mock.calls.filter(([url]) => url.includes('/complete/')).length;
    };
    const press = (action) => document.querySelector(`[data-guided-tour-action="${action}"]`).click();
    const BANNER = `<div data-controller="guided-tour"
        data-guided-tour-steps-url-value="/de/tour/steps/junior"
        data-guided-tour-complete-url-value="/de/tour/complete/junior">
        <button id="banner" data-guided-tour-target="resumeButton" data-guided-tour-role-param="junior"><span data-guided-tour-target="resumeLabel">Start</span></button>
        <button id="menu" hidden data-guided-tour-target="resumeButton" data-guided-tour-generic><span data-guided-tour-target="resumeLabel"></span></button>
    </div>`;

    it('leaving mid-tour is a pause, not a completion, and can be continued at that step', async () => {
        const completions = serve([plain(1), plain(2), plain(3)]);
        const { controller } = await mount('guided-tour', Controller, BANNER);
        expect(document.getElementById('menu').hidden).toBe(true);

        for (const leave of [
            () => press('pause'),
            () => press('close'),
            () => document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' })),
        ]) {
            localStorage.clear();
            await controller.start({ params: { role: 'junior' } });
            await tick();
            press('next');
            await tick();
            leave();
            expect(completions()).toBe(0);
            expect(controller.popoverEl).toBeNull();
            expect(controller.readPaused()).toMatchObject({ tour_id: 'junior', step_id: 's2', step: 2, total: 3 });
        }

        expect(document.getElementById('menu').hidden).toBe(false);
        expect(document.getElementById('menu').dataset.guidedTourRoleParam).toBe('junior');
        expect(document.querySelector('#banner span').textContent).not.toBe('Start');

        await controller.start({ params: { role: 'junior', resume: true } });
        expect(controller.currentIndex).toBe(1);
        await controller.start({ params: { role: 'junior' } });
        expect(controller.currentIndex).toBe(0);
    });

    it('the last step completes the tour and opens the next task', async () => {
        const visit = vi.fn();
        window.Turbo = { visit };
        const completions = serve([plain(1)], { label: 'Erstes Asset', url: '/de/asset/new' });
        localStorage.setItem('lih.tour.paused', JSON.stringify({ tour_id: 'junior', step_id: 's1', step: 1, total: 1 }));
        const { controller } = await mount('guided-tour', Controller, BANNER);
        await controller.start({ params: { role: 'junior' } });
        await tick();

        expect(document.activeElement.dataset.guidedTourAction).toBe('finish-next');
        press('finish-next');
        await tick();

        expect(completions()).toBe(1);
        expect(visit).toHaveBeenCalledWith('/de/asset/new');
        expect(controller.readPaused()).toBeNull();
        expect(document.getElementById('menu').hidden).toBe(true);
        delete window.Turbo;
    });

    it('keeps the whole popover inside the viewport, whatever the target', async () => {
        const { controller } = await mount('guided-tour', Controller, FIXTURE);
        controller.buildUi();
        Object.defineProperty(controller.popoverEl, 'offsetWidth', { value: 440 });
        Object.defineProperty(controller.popoverEl, 'offsetHeight', { value: 260 });
        vi.stubGlobal('innerWidth', 1366);
        vi.stubGlobal('innerHeight', 680);

        const targets = [[10, 10, 1340, 60], [10, 600, 200, 60], [1200, 300, 150, 40], [0, 0, 1366, 680], [20, -400, 1300, 1500], [600, 200, 100, 300]];
        for (const [left, top, width, height] of targets) {
            const el = document.createElement('div');
            el.getBoundingClientRect = () => ({ top, left, width, height, right: left + width, bottom: top + height });
            for (const placement of ['bottom', 'top', 'left', 'right', 'center']) {
                controller.positionPopover(el, placement);
                const x = parseFloat(controller.popoverEl.style.left);
                const y = parseFloat(controller.popoverEl.style.top);
                expect(x, `${placement} ${left}/${top}`).toBeGreaterThanOrEqual(8);
                expect(y, `${placement} ${left}/${top}`).toBeGreaterThanOrEqual(8);
                expect(x + 440, `${placement} ${left}/${top}`).toBeLessThanOrEqual(1358);
                expect(y + 260, `${placement} ${left}/${top}`).toBeLessThanOrEqual(672);
            }
        }
        vi.unstubAllGlobals();
    });

    it('runs on a phone, with the position left to the stylesheet', async () => {
        serve([plain(1), plain(2)]);
        vi.stubGlobal('innerWidth', 390);
        const { controller } = await mount('guided-tour', Controller, FIXTURE);
        await controller.start({ params: { role: 'junior' } });
        await tick();

        expect(controller.popoverEl).not.toBeNull();
        expect(controller.popoverEl.style.top).toBe('');
        vi.unstubAllGlobals();
    });

    it('a cached Turbo preview does not use up the resume blob', async () => {
        document.documentElement.setAttribute('data-turbo-preview', '');
        localStorage.setItem('lih.tour.resume', JSON.stringify({ index: 0, tour_id: 'junior', at: Date.now(), steps: [plain(1)] }));
        await mount('guided-tour', Controller, FIXTURE);
        document.documentElement.removeAttribute('data-turbo-preview');

        expect(localStorage.getItem('lih.tour.resume')).not.toBeNull();
    });

    it('scrolls to the target only after Turbo has put the new page to its top', async () => {
        window.Turbo = { visit: vi.fn() };
        const jump = vi.spyOn(window, 'scrollTo').mockImplementation(() => {});
        const step = { ...plain(1), url: '/de/document', target: '#anchor' };
        localStorage.setItem('lih.tour.resume', JSON.stringify({ index: 0, tour_id: 'auditor', at: Date.now(), steps: [step] }));
        window.history.pushState({}, '', '/de/document');
        const { controller } = await mount('guided-tour', Controller, `${FIXTURE}<div id="anchor"></div>`);
        const render = vi.spyOn(controller, 'scrollToTargetThenRender').mockImplementation(() => {});
        box(document.getElementById('anchor'), 100, 20);
        await tick();
        expect(render).not.toHaveBeenCalled();

        document.dispatchEvent(new Event('turbo:load'));
        await tick();
        expect(render).toHaveBeenCalledTimes(1);
        // scroll-behavior: smooth would leave Turbo's own jump running
        expect(jump).toHaveBeenCalledWith({ top: 0, behavior: 'instant' });
        delete window.Turbo;
    });

    it('jumps to a target far down the page instead of scrolling for seconds', async () => {
        const { controller } = await mount('guided-tour', Controller, `${FIXTURE}<div id="far"></div>`);
        vi.spyOn(controller, 'renderStepContent').mockImplementation(() => {});
        const target = document.getElementById('far');
        target.scrollIntoView = vi.fn();
        target.getBoundingClientRect = () => ({ top: 5000, bottom: 5100, left: 0, right: 100, width: 100, height: 100 });
        controller.scrollToTargetThenRender(target, plain(1));
        expect(target.scrollIntoView).toHaveBeenCalledWith(expect.objectContaining({ behavior: 'instant' }));
    });

    it('a closed off-canvas menu beside the page is not a target', async () => {
        const { controller } = await mount('guided-tour', Controller, `${FIXTURE}<nav id="menu"></nav>`);
        document.getElementById('menu').getBoundingClientRect = () => ({ top: 0, left: -320, right: 0, bottom: 600, width: 320, height: 600 });

        expect(controller.findTarget('#menu')).toBeNull();
    });
});
