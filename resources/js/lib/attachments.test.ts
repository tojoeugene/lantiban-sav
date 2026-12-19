import { describe, expect, it } from 'vite-plus/test';
import {
    attachmentLimitLabel,
    attachmentSizeError,
    formatFileSize,
} from './attachments';

describe('formatFileSize', () => {
    it('has no size when it is unknown', () => {
        expect(formatFileSize(null)).toBeNull();
    });

    it('counts small files in bytes', () => {
        expect(formatFileSize(0)).toBe('0 o');
        expect(formatFileSize(512)).toBe('512 o');
    });

    it('rounds kilobytes to whole numbers', () => {
        expect(formatFileSize(225_280)).toBe('220 Ko');
    });

    it('shows one decimal for megabytes with a French comma', () => {
        expect(formatFileSize(1_258_291)).toBe('1,2 Mo');
    });

    it('drops the decimal of a round number of megabytes', () => {
        expect(formatFileSize(35_651_584)).toBe('34 Mo');
    });
});

describe('attachmentSizeError', () => {
    it('accepts a file of exactly the limit', () => {
        expect(attachmentSizeError(20 * 1_048_576, 20)).toBeNull();
    });

    it('refuses a file one byte over the limit, with the limit in the text', () => {
        expect(attachmentSizeError(20 * 1_048_576 + 1, 20)).toBe(
            'Le fichier dépasse 20 Mo.',
        );
        expect(attachmentSizeError(1_048_577, 1)).toBe(
            'Le fichier dépasse 1 Mo.',
        );
    });
});

describe('attachmentLimitLabel', () => {
    it('states the limit under the attach button', () => {
        expect(attachmentLimitLabel(20)).toBe('20 Mo maximum');
    });
});
