import { afterEach, beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { RealtimeEvent } from '@/types/enums.generated';
import {
    CONVERSATION_EVENTS,
    createFallback,
    createReloadScheduler,
    deactivatedLoginUrl,
    echoEvent,
    handleSessionTerminated,
    LIST_PROPS,
    THREAD_PROPS,
} from './realtime';

beforeEach(() => {
    vi.useFakeTimers();
});

afterEach(() => {
    vi.useRealTimers();
});

describe('events', () => {
    it('prefixes a custom broadcast name with a dot', () => {
        expect(echoEvent('message.received')).toBe('.message.received');
    });

    it('listens to every exported event but the session and notification ones', () => {
        expect(CONVERSATION_EVENTS).toContain(RealtimeEvent.MessageReceived);
        expect(CONVERSATION_EVENTS).toContain(RealtimeEvent.AttachmentFailed);
        expect(CONVERSATION_EVENTS).not.toContain(RealtimeEvent.SessionTerminated);
        expect(CONVERSATION_EVENTS).not.toContain(RealtimeEvent.NotificationCreated);
        expect(CONVERSATION_EVENTS).toHaveLength(Object.values(RealtimeEvent).length - 2);
    });
});

describe('createReloadScheduler', () => {
    it('runs one reload on the union of the props of a burst within 300 ms', () => {
        const reload = vi.fn();
        const scheduler = createReloadScheduler({ reload });

        scheduler.request(LIST_PROPS);
        vi.advanceTimersByTime(100);
        scheduler.request(LIST_PROPS);
        vi.advanceTimersByTime(100);
        scheduler.request([...LIST_PROPS, ...THREAD_PROPS]);

        expect(reload).not.toHaveBeenCalled();

        vi.advanceTimersByTime(300);

        expect(reload).toHaveBeenCalledTimes(1);
        expect(reload.mock.calls[0]?.[0].sort()).toEqual(
            ['conversation', 'conversationHistory', 'conversations', 'navigation', 'thread'],
        );
    });

    it('starts a new burst after a reload', () => {
        const reload = vi.fn();
        const scheduler = createReloadScheduler({ reload });

        scheduler.request(THREAD_PROPS);
        vi.advanceTimersByTime(300);
        scheduler.request(LIST_PROPS);
        vi.advanceTimersByTime(300);

        expect(reload).toHaveBeenCalledTimes(2);
        expect(reload.mock.calls[1]?.[0]).toEqual([...LIST_PROPS]);
    });

    it('drops the pending reload when cancelled', () => {
        const reload = vi.fn();
        const scheduler = createReloadScheduler({ reload });

        scheduler.request(LIST_PROPS);
        scheduler.cancel();
        vi.advanceTimersByTime(1000);

        expect(reload).not.toHaveBeenCalled();
    });
});

describe('createFallback', () => {
    function setup() {
        const reload = vi.fn();
        const onBanner = vi.fn();

        return { reload, onBanner, fallback: createFallback({ reload, onBanner }) };
    }

    it('never shows the banner when the connection is made within 3 s of loading', () => {
        const { fallback, onBanner, reload } = setup();

        fallback.status('connecting');
        vi.advanceTimersByTime(2999);
        fallback.status('connected');
        vi.advanceTimersByTime(60000);

        expect(onBanner).not.toHaveBeenCalledWith(true);
        expect(reload).not.toHaveBeenCalled();
    });

    it('shows the banner after 3 s and reloads every 30 s while not connected', () => {
        const { fallback, onBanner, reload } = setup();

        fallback.status('connecting');
        fallback.status('disconnected');
        vi.advanceTimersByTime(2999);

        expect(onBanner).not.toHaveBeenCalled();

        vi.advanceTimersByTime(1);

        expect(onBanner).toHaveBeenLastCalledWith(true);
        expect(reload).not.toHaveBeenCalled();

        vi.advanceTimersByTime(30000);

        expect(reload).toHaveBeenCalledTimes(1);

        vi.advanceTimersByTime(60000);

        expect(reload).toHaveBeenCalledTimes(3);
    });

    it('hides the banner, stops the poller and reloads once when the connection returns', () => {
        const { fallback, onBanner, reload } = setup();

        fallback.status('connecting');
        vi.advanceTimersByTime(3000);
        fallback.status('connected');

        expect(onBanner).toHaveBeenLastCalledWith(false);
        expect(reload).toHaveBeenCalledTimes(1);

        vi.advanceTimersByTime(120000);

        expect(reload).toHaveBeenCalledTimes(1);
    });

    it('reloads once after a short drop of an established connection, without banner', () => {
        const { fallback, onBanner, reload } = setup();

        fallback.status('connected');
        fallback.status('reconnecting');
        vi.advanceTimersByTime(1000);
        fallback.status('connected');

        expect(onBanner).not.toHaveBeenCalledWith(true);
        expect(reload).toHaveBeenCalledTimes(1);
    });

    it('stops every timer when stopped', () => {
        const { fallback, onBanner, reload } = setup();

        fallback.status('disconnected');
        vi.advanceTimersByTime(3000);
        fallback.stop();
        vi.advanceTimersByTime(120000);

        expect(onBanner).toHaveBeenCalledTimes(1);
        expect(reload).not.toHaveBeenCalled();
    });
});

describe('handleSessionTerminated', () => {
    it('leaves every channel, disconnects, then goes to the login page with the deactivation notice', () => {
        const calls: string[] = [];

        handleSessionTerminated({
            leaveAll: () => calls.push('leaveAll'),
            disconnect: () => calls.push('disconnect'),
            navigate: (url) => calls.push(`navigate:${url}`),
        });

        expect(calls).toEqual(['leaveAll', 'disconnect', 'navigate:/login?compte=desactive']);
        expect(deactivatedLoginUrl()).toBe('/login?compte=desactive');
    });
});
