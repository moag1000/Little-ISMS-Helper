/**
 * Turbo-Stream-Aktion `visit`: nach dem Speichern im Dialog zum Datensatz wechseln, statt auf der Liste zu bleiben
 * (#1662: Geschäftsprozess, wo als Nächstes die BIA ansteht). Nur Ziele auf derselben Herkunft.
 *
 *   <turbo-stream action="visit" location="/de/bcm/business-process/7"><template></template></turbo-stream>
 */
export function registerVisitAction(Turbo) {
    if (!Turbo?.StreamActions) {
        return;
    }
    Turbo.StreamActions.visit = function visit() {
        const target = new URL(this.getAttribute('location') ?? '', window.location.href);
        if (target.origin === window.location.origin) {
            Turbo.visit(target.href);
        }
    };
}
