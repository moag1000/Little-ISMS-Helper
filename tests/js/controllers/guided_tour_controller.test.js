import { describe, it, expect, afterEach, vi } from 'vitest';
import Controller from '../../../assets/controllers/guided_tour_controller.js';
import { mount, stopAll } from '../support/mount.js';

const FIXTURE = `<div data-controller="guided-tour"
    data-guided-tour-steps-url-value="/de/tour/steps/junior"
    data-guided-tour-complete-url-value="/de/tour/complete/junior"></div>`;

function box(el, width, height) {
    el.getBoundingClientRect = () => ({ top: 10, left: 10, right: 10 + width, bottom: 10 + height, width, height });
}

describe('guided-tour controller', () => {
    afterEach(() => {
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
});
