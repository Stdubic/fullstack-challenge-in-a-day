import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/vue';
import WalletOverview from '@/components/WalletOverview.vue';
import axios from 'axios';
import { useToast } from 'vue-toastification';

vi.mock('axios');
vi.mock('vue-toastification');

const mockToast = {
    success: vi.fn(),
    error: vi.fn(),
    info: vi.fn(),
    warning: vi.fn(),
};

vi.mocked(useToast).mockReturnValue(mockToast);

describe('WalletOverview', () => {
    const mockProfile = {
        balance: 10000.50,
        assets: [
            {
                symbol: 'BTC',
                amount: 1.5,
                locked_amount: 0.5,
                available: 1.0,
            },
            {
                symbol: 'ETH',
                amount: 10.0,
                locked_amount: 2.0,
                available: 8.0,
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
            status: 1, // Open
        },
        {
            id: 2,
            symbol: 'ETH',
            side: 'sell',
            price: 3000,
            amount: 1.0,
            status: 2, // Filled
        },
        {
            id: 3,
            symbol: 'BTC',
            side: 'sell',
            price: 51000,
            amount: 0.2,
            status: 1, // Open
        },
    ];

    beforeEach(() => {
        vi.clearAllMocks();
    });

    it('renders wallet overview with balance', () => {
        render(WalletOverview, {
            props: {
                profile: mockProfile,
                orders: [],
            },
        });

        expect(screen.getByText('Wallet & Orders')).toBeInTheDocument();
        expect(screen.getByText('USD Balance')).toBeInTheDocument();
        expect(screen.getByText('$10000.50')).toBeInTheDocument();
    });

    it('displays assets with available and locked amounts', () => {
        render(WalletOverview, {
            props: {
                profile: mockProfile,
                orders: [],
            },
        });

        expect(screen.getByText('Assets')).toBeInTheDocument();
        expect(screen.getByText('BTC')).toBeInTheDocument();
        expect(screen.getByText('ETH')).toBeInTheDocument();
        expect(screen.getByText(/Available: 1/)).toBeInTheDocument();
        expect(screen.getByText(/Locked: 0.5/)).toBeInTheDocument();
    });

    it('shows "No assets" when profile has no assets', () => {
        render(WalletOverview, {
            props: {
                profile: { balance: 1000, assets: [] },
                orders: [],
            },
        });

        expect(screen.getByText('No assets')).toBeInTheDocument();
    });

    it('displays orders list', () => {
        render(WalletOverview, {
            props: {
                profile: mockProfile,
                orders: mockOrders,
            },
        });

        expect(screen.getByText('Orders')).toBeInTheDocument();
        expect(screen.getByText(/BUY 0.1 BTC/)).toBeInTheDocument();
        expect(screen.getByText(/SELL 1 ETH/)).toBeInTheDocument();
        expect(screen.getByText(/SELL 0.2 BTC/)).toBeInTheDocument();
    });

    it('shows order status correctly', () => {
        render(WalletOverview, {
            props: {
                profile: mockProfile,
                orders: mockOrders,
            },
        });

        const statusTexts = screen.getAllByText(/Open|Filled/);
        expect(statusTexts.length).toBeGreaterThan(0);
    });

    it('shows cancel button for open orders only', () => {
        render(WalletOverview, {
            props: {
                profile: mockProfile,
                orders: mockOrders,
            },
        });

        const cancelButtons = screen.getAllByText('Cancel');
        expect(cancelButtons).toHaveLength(2); // Two open orders
    });

    it('does not show cancel button for filled orders', () => {
        const filledOrders = [
            {
                id: 2,
                symbol: 'ETH',
                side: 'sell',
                price: 3000,
                amount: 1.0,
                status: 2, // Filled
            },
        ];

        render(WalletOverview, {
            props: {
                profile: mockProfile,
                orders: filledOrders,
            },
        });

        expect(screen.queryByText('Cancel')).not.toBeInTheDocument();
    });

    it('cancels order and emits event', async () => {
        const { emitted } = render(WalletOverview, {
            props: {
                profile: mockProfile,
                orders: mockOrders,
            },
        });

        axios.post.mockResolvedValue({ data: { message: 'Order cancelled' } });

        const cancelButtons = screen.getAllByText('Cancel');
        await fireEvent.click(cancelButtons[0]);

        await waitFor(() => {
            expect(axios.post).toHaveBeenCalledWith('/api/orders/1/cancel');
        });

        expect(emitted('order-cancelled')).toBeTruthy();
    });

    it('handles cancel error and shows alert', async () => {
        render(WalletOverview, {
            props: {
                profile: mockProfile,
                orders: mockOrders,
            },
        });

        axios.post.mockRejectedValue(new Error('Network error'));

        const cancelButtons = screen.getAllByText('Cancel');
        await fireEvent.click(cancelButtons[0]);

        await waitFor(() => {
            expect(mockToast.error).toHaveBeenCalledWith('Failed to cancel order', expect.any(Object));
        });
    });

    it('displays balance as 0.00 when profile is null', () => {
        render(WalletOverview, {
            props: {
                profile: null,
                orders: [],
            },
        });

        expect(screen.getByText('$0.00')).toBeInTheDocument();
    });

    it('displays order price and amount correctly', () => {
        render(WalletOverview, {
            props: {
                profile: mockProfile,
                orders: mockOrders,
            },
        });

        expect(screen.getByText(/@ \$50000/)).toBeInTheDocument();
        expect(screen.getByText(/@ \$3000/)).toBeInTheDocument();
        expect(screen.getByText(/@ \$51000/)).toBeInTheDocument();
    });
});

