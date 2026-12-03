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
});
