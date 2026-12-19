import { describe, expect, it } from 'vite-plus/test';
import { contextCustomerState } from './customers';

describe('contextCustomerState', () => {
    it('lists the linked customers, even for who cannot link', () => {
        expect(contextCustomerState([{ id: 1 }], true)).toBe('linked');
        expect(contextCustomerState([{ id: 1 }], false)).toBe('linked');
    });

    it('offers « Lier à un client » without a customer to who can link', () => {
        expect(contextCustomerState([], true)).toBe('link');
    });

    it('says no customer is linked to who cannot link', () => {
        expect(contextCustomerState([], false)).toBe('none');
    });
});
