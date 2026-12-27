import { describe, it, expect, vi } from 'vitest';
import { registerVisitAction } from '../../assets/js/turbo-stream-visit.js';

function run(location) {
    const Turbo = { StreamActions: {}, visit: vi.fn() };
    registerVisitAction(Turbo);
    Turbo.StreamActions.visit.call({ getAttribute: () => location });
    return Turbo;
}

describe('turbo-stream action visit (#1662)', () => {
    it('opens the record after saving in the dialog', () => {
        const Turbo = run('/de/bcm/business-process/7');
        expect(Turbo.visit).toHaveBeenCalledWith(new URL('/de/bcm/business-process/7', window.location.href).href);
    });

    it('never leaves the origin', () => {
        expect(run('https://example.org/x').visit).not.toHaveBeenCalled();
    });
});
