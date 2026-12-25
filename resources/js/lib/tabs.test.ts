import { describe, expect, it } from 'vite-plus/test';
import { nextTab } from './tabs';

const tabs = ['users', 'teams', 'other'];

describe('nextTab', () => {
    it('moves with the arrows and wraps around', () => {
        expect(nextTab(tabs, 'users', 'ArrowRight')).toBe('teams');
        expect(nextTab(tabs, 'other', 'ArrowRight')).toBe('users');
        expect(nextTab(tabs, 'users', 'ArrowLeft')).toBe('other');
    });

    it('jumps to the first and last tab', () => {
        expect(nextTab(tabs, 'teams', 'Home')).toBe('users');
        expect(nextTab(tabs, 'teams', 'End')).toBe('other');
    });

    it('ignores other keys and a tab that is not listed', () => {
        expect(nextTab(tabs, 'users', 'ArrowDown')).toBeNull();
        expect(nextTab(tabs, 'users', 'Enter')).toBeNull();
        expect(nextTab(tabs, 'missing', 'Home')).toBeNull();
        expect(nextTab([], 'users', 'End')).toBeNull();
    });
});
