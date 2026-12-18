import { describe, expect, it } from 'vite-plus/test';
import { SendStatus } from '@/types/enums.generated';
import {
    failedReplyCount,
    failureBannerText,
    sendStatusView,
    showFailureBanner,
} from './sendStatus';

const message = (sendStatus: SendStatus | null) => ({ sendStatus });

describe('sendStatusView', () => {
    it('labels the three statuses', () => {
        expect(sendStatusView(SendStatus.Pending).label).toBe(
            'Envoi en cours…',
        );
        expect(sendStatusView(SendStatus.Sent).label).toBe('Envoyé');
        expect(sendStatusView(SendStatus.Failed).label).toBe(
            "Échec de l'envoi",
        );
    });

    it('gives each status its icon and tone', () => {
        expect(sendStatusView(SendStatus.Pending)).toMatchObject({
            icon: 'clock',
            tone: 'muted',
        });
        expect(sendStatusView(SendStatus.Sent)).toMatchObject({
            icon: 'check',
            tone: 'success',
        });
        expect(sendStatusView(SendStatus.Failed)).toMatchObject({
            icon: 'alert',
            tone: 'destructive',
        });
    });
});

describe('failure banner', () => {
    it('counts only failed replies', () => {
        expect(
            failedReplyCount([
                message(null),
                message(SendStatus.Sent),
                message(SendStatus.Pending),
                message(SendStatus.Failed),
                message(SendStatus.Failed),
            ]),
        ).toBe(2);
    });

    it('shows for two failed replies and not for one or none', () => {
        expect(showFailureBanner([])).toBe(false);
        expect(showFailureBanner([message(SendStatus.Failed)])).toBe(false);
        expect(
            showFailureBanner([
                message(SendStatus.Failed),
                message(SendStatus.Sent),
                message(SendStatus.Failed),
            ]),
        ).toBe(true);
    });

    it('words the banner with the count', () => {
        expect(failureBannerText(3)).toBe(
            "3 réponses n'ont pas été envoyées. Réessayez sous chaque réponse en échec.",
        );
    });
});
