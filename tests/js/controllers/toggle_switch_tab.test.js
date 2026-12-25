import { describe, it, expect, afterEach } from 'vitest';
import Controller from '../../../assets/controllers/toggle_controller.js';
import { mount, stopAll, tick } from '../support/mount.js';

// Business process page: the tabs sit in the card header (controller element), the panes in the card body.
const CARD = `
  <div class="card">
    <div class="card-header" data-controller="toggle">
      <a class="nav-link active" data-action="click->toggle#switchTab" data-tab="general" href="#">A</a>
      <a class="nav-link" data-action="click->toggle#switchTab" data-tab="bia" href="#">B</a>
    </div>
    <div class="card-body">
      <div class="tab-content active" data-tab-content="general">general</div>
      <div class="tab-content d-none" data-tab-content="bia">bia</div>
    </div>
  </div>`;

describe('toggle controller — switchTab', () => {
    afterEach(() => stopAll());

    it('shows the pane that sits outside the controller element and hides the others', async () => {
        await mount('toggle', Controller, CARD);

        document.querySelector('[data-tab="bia"]').click();
        await tick();

        expect(document.querySelector('[data-tab-content="bia"]').classList.contains('d-none')).toBe(false);
        expect(document.querySelector('[data-tab-content="bia"]').classList.contains('active')).toBe(true);
        expect(document.querySelector('[data-tab-content="general"]').classList.contains('d-none')).toBe(true);
    });

    it('marks only the clicked tab as active, whatever its class name', async () => {
        await mount('toggle', Controller, CARD);

        document.querySelector('[data-tab="bia"]').click();
        await tick();

        expect(document.querySelector('[data-tab="general"]').classList.contains('active')).toBe(false);
        expect(document.querySelector('[data-tab="bia"]').classList.contains('active')).toBe(true);
    });
});
