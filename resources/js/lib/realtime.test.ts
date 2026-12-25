import { afterEach, beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { RealtimeEvent } from '@/types/enums.generated';
import {
    CONVERSATION_EVENTS,
    CONVERSATION_TICKET_PROPS,
    createFallback,
    createReloadScheduler,
    DASHBOARD_PROPS,
    deactivatedLoginUrl,
    echoEvent,
    fallbackProps,
    handleSessionTerminated,
    LIST_PROPS,
    lostElementDecision,
    lostElementUrl,
    THREAD_PROPS,
    TICKET_DETAIL_PROPS,
    TICKET_EVENTS,
    TICKET_LIST_PROPS,
    ticketSignalProps,
    WORKLOAD_PROPS,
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

    it('listens to every exported event but the ticket, session and notification ones', () => {
        expect(CONVERSATION_EVENTS).toContain(RealtimeEvent.MessageReceived);
        expect(CONVERSATION_EVENTS).toContain(RealtimeEvent.AttachmentFailed);
        expect(CONVERSATION_EVENTS).not.toContain(RealtimeEvent.SessionTerminated);
        expect(CONVERSATION_EVENTS).not.toContain(RealtimeEvent.NotificationCreated);
        expect(CONVERSATION_EVENTS).toContain(RealtimeEvent.ConversationAssigned);
        expect(CONVERSATION_EVENTS).not.toContain(RealtimeEvent.TicketAssigned);
        expect(CONVERSATION_EVENTS).toHaveLength(
            Object.values(RealtimeEvent).length - TICKET_EVENTS.length - 2,
        );
    });

    it('keeps the six ticket events apart', () => {
        expect([...TICKET_EVENTS].sort()).toEqual([
            'ticket.assigned',
            'ticket.comment_added',
            'ticket.created',
            'ticket.messages_added',
            'ticket.status_changed',
            'ticket.updated',
        ]);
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

describe('ticket props', () => {
    it('never reloads the option lists of the dialogs', () => {
        [...TICKET_LIST_PROPS, ...TICKET_DETAIL_PROPS, ...CONVERSATION_TICKET_PROPS].forEach(
            (prop) =>
                expect(['assignmentTeams', 'teamOptions', 'customerOptions']).not.toContain(prop),
        );
    });

    it('reloads the list and the open conversation on any ticket signal', () => {
        expect(ticketSignalProps('tickets/Index', {}, 7)).toEqual(TICKET_LIST_PROPS);
        expect(ticketSignalProps('conversations/Index', { conversationOpen: true }, 7)).toEqual(
            CONVERSATION_TICKET_PROPS,
        );
    });

    it('reloads the counter only without an open conversation', () => {
        expect(ticketSignalProps('conversations/Index', { conversationOpen: false }, 7)).toEqual([
            'navigation',
        ]);
    });

    it('reloads the detail for its own ticket, otherwise the counter only', () => {
        expect(ticketSignalProps('tickets/Show', { openTicketId: 7 }, 7)).toEqual(
            TICKET_DETAIL_PROPS,
        );
        expect(ticketSignalProps('tickets/Show', { openTicketId: 7 }, 8)).toEqual(['navigation']);
    });

    it('makes one reload of a mixed burst', () => {
        const reload = vi.fn();
        const scheduler = createReloadScheduler({ reload });

        scheduler.request([...LIST_PROPS, ...THREAD_PROPS]);
        scheduler.request(CONVERSATION_TICKET_PROPS);
        scheduler.request(CONVERSATION_TICKET_PROPS);
        vi.advanceTimersByTime(300);

        expect(reload).toHaveBeenCalledTimes(1);
        expect(reload.mock.calls[0]?.[0].sort()).toEqual([
            'conversation',
            'conversationHistory',
            'conversationTickets',
            'conversations',
            'navigation',
            'thread',
        ]);
    });
});

describe('dashboard', () => {
    it('reloads the figures, the lists and the counters on any ticket signal', () => {
        expect(ticketSignalProps('Dashboard', {}, 7)).toEqual(['tiles', 'lists', 'navigation']);
    });

    it('makes one reload of a burst of conversation and ticket events', () => {
        const reload = vi.fn();
        const scheduler = createReloadScheduler({ reload });

        // Événement de conversation, puis deux signaux de ticket.
        scheduler.request(DASHBOARD_PROPS);
        vi.advanceTimersByTime(100);
        scheduler.request(ticketSignalProps('Dashboard', {}, 7));
        scheduler.request(ticketSignalProps('Dashboard', {}, 8));
        vi.advanceTimersByTime(300);

        expect(reload).toHaveBeenCalledTimes(1);
        expect(reload.mock.calls[0]?.[0]).toEqual(['tiles', 'lists', 'navigation']);
    });
});

describe('workload', () => {
    it('reloads the rows, the free tickets and the counters on any ticket signal', () => {
        expect(ticketSignalProps('Workload', {}, 7)).toEqual(['members', 'unassigned', 'navigation']);
    });

    it('makes one reload of a burst of conversation and ticket events', () => {
        const reload = vi.fn();
        const scheduler = createReloadScheduler({ reload });

        scheduler.request(WORKLOAD_PROPS);
        scheduler.request(ticketSignalProps('Workload', {}, 7));
        vi.advanceTimersByTime(300);

        expect(reload).toHaveBeenCalledTimes(1);
        expect(reload.mock.calls[0]?.[0]).toEqual(['members', 'unassigned', 'navigation']);
    });

    it('leaves a lost team for the screen without a team', () => {
        expect(lostElementUrl('/charge', '?equipe=3')).toBe('/charge');
        expect(lostElementDecision(404, '/charge', '/charge', false)).toBe('leave');
    });
});

describe('fallbackProps', () => {
    it('reloads what each live screen follows', () => {
        expect(fallbackProps('tickets/Index', false)).toEqual([...TICKET_LIST_PROPS]);
        expect(fallbackProps('tickets/Show', false)).toEqual([...TICKET_DETAIL_PROPS]);
        expect(fallbackProps('conversations/Index', false)).toEqual([...LIST_PROPS]);
        expect(fallbackProps('conversations/Index', true).sort()).toEqual([
            'conversation',
            'conversationHistory',
            'conversationTickets',
            'conversations',
            'navigation',
            'thread',
        ]);
        expect(fallbackProps('Dashboard', false)).toEqual([...DASHBOARD_PROPS]);
        expect(fallbackProps('Workload', false)).toEqual([...WORKLOAD_PROPS]);
        expect(fallbackProps('customers/Index', false)).toEqual([]);
    });
});

describe('lostElementUrl', () => {
    it('goes from a ticket to the default view of the list', () => {
        expect(lostElementUrl('/tickets/12', '?vue=tous')).toBe('/tickets');
    });

    it('goes from a conversation to the list with its filters and page', () => {
        expect(lostElementUrl('/conversations/3')).toBe('/conversations');
        expect(
            lostElementUrl('/conversations/3', '?equipe=2&page=3&fil=4&recherche_client=abc'),
        ).toBe('/conversations?equipe=2&page=3');
    });

    it('is null for any other screen', () => {
        expect(lostElementUrl('/tickets')).toBeNull();
        expect(lostElementUrl('/conversations')).toBeNull();
        expect(lostElementUrl('/customers/1')).toBeNull();
        expect(lostElementUrl('/tickets/abc')).toBeNull();
    });
});

describe('lostElementDecision', () => {
    it('keeps the usual behaviour for another status or another screen', () => {
        expect(lostElementDecision(403, '/tickets/1', '/tickets/1', false)).toBe('default');
        expect(lostElementDecision(500, '/tickets/1', '/tickets/1', true)).toBe('default');
        expect(lostElementDecision(404, '/dashboard', '/dashboard', false)).toBe('default');
    });

    it('ignores a 404 for a page already left', () => {
        expect(lostElementDecision(404, '/tickets/1', '/tickets/2', false)).toBe('ignore');
        expect(lostElementDecision(404, '/tickets/1', '/conversations', true)).toBe('ignore');
    });

    it('leaves the lost element still on screen', () => {
        expect(lostElementDecision(404, '/conversations/3', '/conversations/3', false)).toBe('leave');
    });

    it('waits while a visit or a submit of the user is in flight, then checks again', () => {
        expect(lostElementDecision(404, '/tickets/1', '/tickets/1', true)).toBe('wait');
        // La visite finie, le chemin décide : parti, ou toujours sur l'élément perdu.
        expect(lostElementDecision(404, '/tickets/1', '/customers/4', false)).toBe('ignore');
        expect(lostElementDecision(404, '/tickets/1', '/tickets/1', false)).toBe('leave');
    });
});
