import { describe, it, expect, afterEach } from 'vitest';
import Controller from '../../../assets/controllers/riskmatrix_controller.js';
import { mount, stopAll } from '../support/mount.js';

const risks = (n) => JSON.stringify(Array.from({ length: n }, (_, i) => ({ id: i + 1, name: `Risk ${i + 1}`, probability: 2, impact: 5 })));

describe('riskmatrix controller', () => {
    afterEach(() => stopAll());

    it('shows every risk of a cell as its own link, none on top of another', async () => {
        await mount('riskmatrix', Controller, `
          <div data-controller="riskmatrix" data-riskmatrix-risks-value='${risks(5)}'>
            <div class="isms-risk-matrix__grid">
              <div class="isms-risk-cell" data-probability="2" data-impact="5">10</div>
              <div class="isms-risk-cell" data-probability="1" data-impact="1">1</div>
            </div>
          </div>`);

        const links = document.querySelectorAll('[data-probability="2"][data-impact="5"] a.isms-risk-dot');
        expect(links).toHaveLength(5);
        expect(links[0].getAttribute('href')).toBe('/de/risk/1');
        expect(links[4].getAttribute('aria-label')).toBe('Risk 5');
        expect(document.querySelectorAll('[data-probability="1"] a.isms-risk-dot')).toHaveLength(0);
    });
});
