import { expect, afterEach, vi } from 'vitest';
import { cleanup } from '@testing-library/vue';
import * as matchers from '@testing-library/jest-dom/matchers';

// Extend Vitest's expect with jest-dom matchers
expect.extend(matchers);

// Cleanup after each test
afterEach(() => {
    cleanup();
});

// Mock window.axios
global.axios = {
    get: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
    delete: vi.fn(),
    defaults: {
        headers: {
            common: {},
        },
    },
};

// Mock Pusher
global.Pusher = class Pusher {
    constructor() {}
};

// Mock Laravel Echo
global.Echo = class Echo {
    constructor() {}
    private() {
        return {
            listen: vi.fn(() => ({
                listen: vi.fn(),
            })),
        };
    }
    disconnect() {}
};

// Mock environment variables
import.meta.env = {
    VITE_PUSHER_APP_KEY: 'test-key',
    VITE_PUSHER_APP_CLUSTER: 'test-cluster',
};

// Mock vue-toastification
vi.mock('vue-toastification', () => ({
    useToast: () => ({
        success: vi.fn(),
        error: vi.fn(),
        info: vi.fn(),
        warning: vi.fn(),
    }),
}));

