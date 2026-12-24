import { describe, expect, it } from 'vite-plus/test';
import { notificationProps } from './notifications';

describe('notificationProps', () => {
    it('reloads the navigation dot only when the bell is closed', () => {
        expect(notificationProps('tickets/Show', false)).toEqual(['navigation']);
    });

    it('adds the bell list when the bell is open', () => {
        expect(notificationProps('tickets/Show', true)).toEqual(['navigation', 'notificationBell']);
    });

    it('adds the page list on /notifications, with or without the bell', () => {
        expect(notificationProps('notifications/Index', false)).toEqual(['navigation', 'notifications']);
        expect(notificationProps('notifications/Index', true)).toEqual(['navigation', 'notificationBell', 'notifications']);
    });

    it('never reloads the list or the thread of a conversation, so a draft is kept', () => {
        const props = notificationProps('conversations/Index', true);

        expect(props).toEqual(['navigation', 'notificationBell']);
        expect(props).not.toContain('conversations');
        expect(props).not.toContain('thread');
        expect(props).not.toContain('conversation');
    });
});
