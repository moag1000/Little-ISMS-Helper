import { Controller } from '@hotwired/stimulus';
import { faT } from '../js/fa-i18n.js';
import { escapeHtml, safeUrl } from '../js/fa-escape.js';

/**
 * Notifications Controller - Notification Center
 *
 * Features:
 * - Display in-app notifications
 * - Notification history
 * - Mark as read
 * - Clear all
 * - Persist in sessionStorage (notification text can name people/records: gone with the tab)
 */
export default class extends Controller {
    static targets = [
        'panel',
        'list',
        'badge',
        'empty'
    ];

    static values = {
        storageKey: { type: String, default: 'notifications' },
        maxNotifications: { type: Number, default: 50 },
        // Translation strings
        deleteTitle: { type: String, default: '' },
        viewDetails: { type: String, default: '' },
        emptyTitle: { type: String, default: '' },
        emptyMessage: { type: String, default: '' }
    };

    previouslyFocusedElement = null;

    /** Template-passed label value, else the translated faT() fallback. */
    label(name) {
        const fallback = {
            deleteTitle: () => faT('notifications.delete'),
            viewDetails: () => faT('notifications.view_details'),
            emptyTitle: () => faT('notifications.empty_title'),
            emptyMessage: () => faT('notifications.empty_message'),
        };
        return this[`${name}Value`] || fallback[name]();
    }

    connect() {
        // Load notifications from sessionStorage
        this.loadNotifications();

        // Render notifications
        this.render();

        // Listen for new notifications
        this.boundHandleNewNotification = this.handleNewNotification.bind(this);
        window.addEventListener('new-notification', this.boundHandleNewNotification);

        // ESC to close panel
        this.boundHandleKeydown = this.handleKeydown.bind(this);
        document.addEventListener('keydown', this.boundHandleKeydown);
    }

    disconnect() {
        window.removeEventListener('new-notification', this.boundHandleNewNotification);
        document.removeEventListener('keydown', this.boundHandleKeydown);
    }

    handleKeydown(event) {
        if (!this.hasPanelTarget || !this.panelTarget.classList.contains('show')) {
            return;
        }

        if (event.key === 'Escape') {
            this.close();
        } else if (event.key === 'Tab') {
            // Focus trap
            this.handleTabKey(event);
        }
    }

    handleTabKey(event) {
        const focusableElements = this.getFocusableElements();
        if (focusableElements.length === 0) return;

        const firstElement = focusableElements[0];
        const lastElement = focusableElements[focusableElements.length - 1];

        if (event.shiftKey) {
            if (document.activeElement === firstElement) {
                event.preventDefault();
                lastElement.focus();
            }
        } else {
            if (document.activeElement === lastElement) {
                event.preventDefault();
                firstElement.focus();
            }
        }
    }

    getFocusableElements() {
        const selector = 'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])';
        return Array.from(this.panelTarget.querySelectorAll(selector)).filter(
            el => !el.disabled && el.offsetParent !== null
        );
    }

    loadNotifications() {
        // Earlier versions kept the list in localStorage, where it outlived the session.
        try { localStorage.removeItem(this.storageKeyValue); } catch (e) { /* storage blocked */ }
        let saved = null;
        try { saved = sessionStorage.getItem(this.storageKeyValue); } catch (e) { /* storage blocked */ }

        if (saved) {
            try {
                this.notifications = JSON.parse(saved);
            } catch (e) {
                this.notifications = [];
            }
        } else {
            this.notifications = [];
        }

        // Sort by timestamp (newest first)
        this.notifications.sort((a, b) => b.timestamp - a.timestamp);
    }

    saveNotifications() {
        // Keep only max notifications
        if (this.notifications.length > this.maxNotificationsValue) {
            this.notifications = this.notifications.slice(0, this.maxNotificationsValue);
        }

        try {
            sessionStorage.setItem(this.storageKeyValue, JSON.stringify(this.notifications));
        } catch (e) { /* storage blocked or full */ }
    }

    toggle() {
        if (this.hasPanelTarget) {
            const isOpen = this.panelTarget.classList.contains('show');

            if (isOpen) {
                this.close();
            } else {
                this.open();
            }
        }
    }

    open() {
        if (this.hasPanelTarget) {
            // Save currently focused element to restore on close
            this.previouslyFocusedElement = document.activeElement;

            // Remove inline style that modal manager might have set
            this.panelTarget.style.display = '';

            this.panelTarget.classList.add('show');
            this.panelTarget.classList.remove('d-none');

            // Mark notifications as seen (not necessarily read)
            this.markAllAsSeen();

            // Focus first focusable element
            requestAnimationFrame(() => {
                const focusable = this.getFocusableElements();
                if (focusable.length > 0) {
                    focusable[0].focus();
                }
            });
        }
    }

    close() {
        if (this.hasPanelTarget) {
            this.panelTarget.classList.remove('show');
            setTimeout(() => {
                this.panelTarget.classList.add('d-none');
            }, 300);

            // Restore focus to previously focused element
            if (this.previouslyFocusedElement && typeof this.previouslyFocusedElement.focus === 'function') {
                this.previouslyFocusedElement.focus();
            }
            this.previouslyFocusedElement = null;
        }
    }

    handleBackdropClick(event) {
        if (event.target.classList.contains('notification-panel-backdrop')) {
            this.close();
        }
    }

    handleNewNotification(event) {
        const { type, title, message, link } = event.detail;

        this.addNotification({
            id: Date.now(),
            type: type || 'info', // success, info, warning, danger
            title: title,
            message: message,
            link: link || null,
            timestamp: Date.now(),
            read: false,
            seen: false
        });
    }

    addNotification(notification) {
        // Add to beginning of array
        this.notifications.unshift(notification);

        // Save and render
        this.saveNotifications();
        this.render();

        // Update badge
        this.updateBadge();
    }

    markAsRead(event) {
        const notificationId = parseInt(event.params.id);
        const notification = this.notifications.find(n => n.id === notificationId);

        if (notification) {
            notification.read = true;
            this.saveNotifications();
            this.render();
            this.updateBadge();
        }
    }

    markAllAsRead() {
        this.notifications.forEach(n => n.read = true);
        this.saveNotifications();
        this.render();
        this.updateBadge();
    }

    markAllAsSeen() {
        let changed = false;

        this.notifications.forEach(n => {
            if (!n.seen) {
                n.seen = true;
                changed = true;
            }
        });

        if (changed) {
            this.saveNotifications();
            this.updateBadge();
        }
    }

    deleteNotification(event) {
        const notificationId = parseInt(event.params.id);
        this.notifications = this.notifications.filter(n => n.id !== notificationId);
        this.saveNotifications();
        this.render();
        this.updateBadge();
    }

    async clearAll() {
        if (await window.faConfirm(faT('notifications.confirm_clear_all'), { tone: 'danger' })) {
            this.notifications = [];
            this.saveNotifications();
            this.render();
            this.updateBadge();
        }
    }

    render() {
        if (!this.hasListTarget) return;

        if (this.notifications.length === 0) {
            this.renderEmpty();
            return;
        }

        const html = this.notifications.map(n => this.renderNotification(n)).join('');
        this.listTarget.innerHTML = html;
    }

    renderNotification(notification) {
        const timeAgo = this.getTimeAgo(notification.timestamp);
        const iconClass = this.getIconClass(notification.type);
        const colorClass = this.getColorClass(notification.type);
        // Notifications come from sessionStorage and the server: text is text, never markup (S10).
        const link = safeUrl(notification.link);
        const id = escapeHtml(notification.id);

        return `
            <div class="notification-item ${notification.read ? 'read' : 'unread'}"
                 data-action="click->notifications#markAsRead"
                 data-notifications-id-param="${id}">
                <div class="notification-icon ${colorClass}">
                    <i class="${iconClass}"></i>
                </div>
                <div class="notification-content">
                    <div class="notification-header">
                        <strong class="notification-title">${escapeHtml(notification.title)}</strong>
                        <span class="notification-time">${escapeHtml(timeAgo)}</span>
                    </div>
                    <div class="notification-message">${escapeHtml(notification.message)}</div>
                    ${link ? `<a href="${link}" class="notification-link">${escapeHtml(this.label('viewDetails'))}</a>` : ''}
                </div>
                <button class="notification-delete"
                        data-action="click->notifications#deleteNotification:stop"
                        data-notifications-id-param="${id}"
                        title="${escapeHtml(this.label('deleteTitle'))}">
                    <i class="fa-icon fa-icon--ui-close" aria-hidden="true"></i>
                </button>
            </div>
        `;
    }

    renderEmpty() {
        this.listTarget.innerHTML = `
            <div class="notification-empty">
                <i class="fa-icon fa-icon--bell" style="font-size: 3rem; color: #ccc;" aria-hidden="true"></i>
                <p class="mt-3 mb-0">${this.label('emptyTitle')}</p>
                <p class="text-muted small">${this.label('emptyMessage')}</p>
            </div>
        `;
    }

    updateBadge() {
        if (!this.hasBadgeTarget) return;

        const unreadCount = this.notifications.filter(n => !n.read).length;

        if (unreadCount > 0) {
            this.badgeTarget.textContent = unreadCount > 99 ? '99+' : unreadCount;
            this.badgeTarget.classList.remove('d-none');
        } else {
            this.badgeTarget.classList.add('d-none');
        }
    }

    getIconClass(type) {
        // Aurora-namespaced icon classes (see assets/styles/fairy-aurora-icons.css)
        const icons = {
            success: 'fa-icon fa-icon--status-ok',
            info: 'fa-icon fa-icon--status-info',
            warning: 'fa-icon fa-icon--status-warning',
            danger: 'fa-icon fa-icon--status-critical'
        };
        return icons[type] || icons.info;
    }

    getColorClass(type) {
        const colors = {
            success: 'text-success',
            info: 'text-info',
            warning: 'text-warning',
            danger: 'text-danger'
        };
        return colors[type] || colors.info;
    }

    getTimeAgo(timestamp) {
        const seconds = Math.floor((Date.now() - timestamp) / 1000);

        if (seconds < 60) return faT('notifications.just_now');
        if (seconds < 3600) return faT('notifications.minutes_ago', { '%n%': Math.floor(seconds / 60) });
        if (seconds < 86400) return faT('notifications.hours_ago', { '%n%': Math.floor(seconds / 3600) });
        if (seconds < 604800) return faT('notifications.days_ago', { '%n%': Math.floor(seconds / 86400) });

        return new Date(timestamp).toLocaleDateString(document.documentElement.lang || undefined);
    }

    // Utility method to trigger notifications from other controllers
    static notify({ type, title, message, link }) {
        window.dispatchEvent(new CustomEvent('new-notification', {
            detail: { type, title, message, link }
        }));
    }
}
