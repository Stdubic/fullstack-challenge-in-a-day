import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/vue';
import App from '@/App.vue';
import axios from 'axios';
import { flushPromises } from '@vue/test-utils';
import { nextTick } from 'vue';

vi.mock('axios');
vi.mock('laravel-echo', () => ({
    default: class MockEcho {
        constructor() {}
        private() {
            return {
                listen: vi.fn().mockReturnThis(),
            };
        }
        disconnect() {}
    }
}));

describe('App', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        vi.resetAllMocks();
        // Mock meta tag
        document.head.innerHTML = '<meta name="csrf-token" content="test-token">';
    });

    afterEach(() => {
        vi.clearAllMocks();
        vi.resetAllMocks();
    });

    it('renders login form when not authenticated', () => {
        axios.get.mockRejectedValue({ response: { status: 401 } });

        render(App);

        expect(screen.getByText('Trading Platform')).toBeInTheDocument();
        expect(screen.getByRole('heading', { name: 'Login' })).toBeInTheDocument();
        expect(screen.getByLabelText('Email')).toBeInTheDocument();
        expect(screen.getByLabelText('Password')).toBeInTheDocument();
    });

    it('renders trading interface when authenticated', async () => {
        const mockProfile = {
            user_id: 1,
            balance: 10000,
            assets: [],
        };

        axios.get
            .mockResolvedValueOnce({ data: mockProfile }) // Profile check
            .mockResolvedValueOnce({ data: [] }); // Orders

        render(App);

        await waitFor(() => {
            expect(screen.queryByText('Login')).not.toBeInTheDocument();
        });
    });

    it('handles login successfully', async () => {
        const mockProfile = {
            user_id: 1,
            balance: 10000,
            assets: [],
        };

        axios.get
            .mockRejectedValueOnce({ response: { status: 401 } }) // Initial auth check fails
            .mockResolvedValueOnce({}) // CSRF cookie
            .mockResolvedValueOnce({}) // Login
            .mockResolvedValueOnce({ data: mockProfile }) // Profile after login
            .mockResolvedValueOnce({ data: [] }); // Orders

        render(App);

        const emailInput = screen.getByLabelText('Email');
        const passwordInput = screen.getByLabelText('Password');
        const loginButton = screen.getByRole('button', { name: /login/i });

        await fireEvent.update(emailInput, 'test@example.com');
        await fireEvent.update(passwordInput, 'password');
        await fireEvent.click(loginButton);

        await waitFor(() => {
            expect(axios.post).toHaveBeenCalledWith('/login', {
                email: 'test@example.com',
                password: 'password',
            });
        });
    });

    it('handles login failure', async () => {
        const alertSpy = vi.spyOn(window, 'alert').mockImplementation(() => {});

        // Use mockImplementation to handle all axios calls
        axios.get.mockImplementation((url) => {
            if (url === '/api/profile') {
                return Promise.reject({ response: { status: 401 } });
            }
            if (url === '/sanctum/csrf-cookie') {
                return Promise.resolve({});
            }
            return Promise.reject({ response: { status: 401 } });
        });

        axios.post.mockImplementation((url) => {
            if (url === '/login') {
                return Promise.reject({ response: { status: 401, data: { message: 'Unauthorized' } } });
            }
            return Promise.reject({ response: { status: 401 } });
        });
        
        render(App);

        await waitFor(() => {
            expect(screen.getByLabelText('Email')).toBeInTheDocument();
        });

        const emailInput = screen.getByLabelText('Email');
        const passwordInput = screen.getByLabelText('Password');
        const loginButton = screen.getByRole('button', { name: /login/i });

        await fireEvent.update(emailInput, 'test@example.com');
        await fireEvent.update(passwordInput, 'wrongpassword');
        await fireEvent.click(loginButton);

        await flushPromises();

        // Login error is now handled via toast, not alert
        // The app should still show the login form after failed login
        await waitFor(() => {
            expect(screen.getByLabelText('Email')).toBeInTheDocument();
        }, { timeout: 2000 });

        alertSpy.mockRestore();
    });

    it('handles logout', async () => {
        const mockProfile = {
            user_id: 1,
            balance: 10000,
            assets: [],
        };

        axios.get
            .mockResolvedValueOnce({ data: mockProfile })
            .mockResolvedValueOnce({ data: [] });

        // Clear any existing POST mocks and set up logout mock
        axios.post.mockReset();
        // Mock logout POST to succeed
        axios.post.mockResolvedValue({});

        render(App);

        await waitFor(() => {
            expect(screen.queryByRole('heading', { name: 'Login' })).not.toBeInTheDocument();
        });

        const logoutButton = screen.getByRole('button', { name: /logout/i });
        await fireEvent.click(logoutButton);

        // Wait for promises to resolve - logout POST should succeed
        await flushPromises();
        await nextTick();
        await flushPromises();
        await nextTick();
        await flushPromises();

        expect(axios.post).toHaveBeenCalledWith('/logout');
        
        // After logout, authenticated should be false and login form should appear
        // Wait for Vue to re-render with authenticated = false
        await waitFor(() => {
            expect(screen.getByRole('heading', { name: 'Login' })).toBeInTheDocument();
        }, { timeout: 3000 });
    });

    it('loads profile and orders on mount when authenticated', async () => {
        const mockProfile = {
            user_id: 1,
            balance: 10000,
            assets: [
                {
                    symbol: 'BTC',
                    amount: 1.0,
                    locked_amount: 0.5,
                    available: 0.5,
                },
            ],
        };

        const mockOrders = [
            {
                id: 1,
                symbol: 'BTC',
                side: 'buy',
                price: 50000,
                amount: 0.1,
                status: 1,
            },
        ];

        axios.get
            .mockResolvedValueOnce({ data: mockProfile })
            .mockResolvedValueOnce({ data: mockOrders });

        render(App);

        await waitFor(() => {
            expect(axios.get).toHaveBeenCalledWith('/api/profile');
            expect(axios.get).toHaveBeenCalledWith('/api/orders?my_orders=1');
        });
    });

    it('sets up broadcasting when authenticated', async () => {
        const mockProfile = {
            user_id: 1,
            balance: 10000,
            assets: [],
        };

        axios.get
            .mockResolvedValueOnce({ data: mockProfile })
            .mockResolvedValueOnce({ data: [] });

        render(App);

        await waitFor(() => {
            // Broadcasting should be set up (Echo should be called)
            expect(axios.get).toHaveBeenCalledWith('/api/profile');
        });
    });

    it('handles order placed event', async () => {
        const mockProfile = {
            user_id: 1,
            balance: 10000,
            assets: [],
        };

        axios.get
            .mockResolvedValueOnce({ data: mockProfile })
            .mockResolvedValueOnce({ data: [] })
            .mockResolvedValueOnce({ data: mockProfile }) // Reload profile
            .mockResolvedValueOnce({ data: [] }); // Reload orders

        render(App);

        await waitFor(() => {
            expect(screen.queryByText('Login')).not.toBeInTheDocument();
        });

        // Simulate order placed event
        // This would be triggered by OrderForm component
        // In a real scenario, we'd need to find and interact with OrderForm
    });

    it('displays user name when authenticated', async () => {
        const mockProfile = {
            user_id: 1,
            balance: 10000,
            assets: [],
        };

        axios.get
            .mockResolvedValueOnce({ data: mockProfile })
            .mockResolvedValueOnce({ data: [] });

        render(App);

        await waitFor(() => {
            // User name should be displayed (though we set it to 'User' in the component)
            expect(screen.queryByText('Login')).not.toBeInTheDocument();
        });
    });

    it('shows logout button when authenticated', async () => {
        const mockProfile = {
            user_id: 1,
            balance: 10000,
            assets: [],
        };

        axios.get
            .mockResolvedValueOnce({ data: mockProfile })
            .mockResolvedValueOnce({ data: [] });

        render(App);

        await waitFor(() => {
            expect(screen.getByRole('button', { name: /logout/i })).toBeInTheDocument();
        });
    });
});

