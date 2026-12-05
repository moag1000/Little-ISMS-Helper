import { describe, it, expect, beforeEach } from 'vitest';
import Controller from '../../../assets/controllers/notifications_controller.js';

// Notification text can name people and records: it lives in the tab (sessionStorage) only.
describe('notifications storage', () => {
    let c;
    beforeEach(() => {
        localStorage.clear();
        sessionStorage.clear();
        c = Object.create(Controller.prototype);
        Object.defineProperty(c, 'storageKeyValue', { value: 'notifications' });
        Object.defineProperty(c, 'maxNotificationsValue', { value: 50 });
        c.notifications = [{ id: 1, title: 'Anna M. hat gemeldet', timestamp: 1 }];
    });

    it('saves to sessionStorage only', () => {
        c.saveNotifications();
        expect(sessionStorage.getItem('notifications')).not.toBeNull();
        expect(localStorage.getItem('notifications')).toBeNull();
    });

    it('loading removes a list left in localStorage by an earlier version', () => {
        localStorage.setItem('notifications', '[{"id":9,"title":"alt","timestamp":1}]');
        c.loadNotifications();
        expect(localStorage.getItem('notifications')).toBeNull();
        expect(c.notifications).toEqual([]);
    });
});
