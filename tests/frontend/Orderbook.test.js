import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render, screen, waitFor } from '@testing-library/vue';
import Orderbook from '@/components/Orderbook.vue';
import axios from 'axios';
import { nextTick } from 'vue';

vi.mock('axios');

describe('Orderbook', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('renders orderbook with symbol', () => {
        render(Orderbook, {
            props: {
                symbol: 'BTC',
            },
        });

        expect(screen.getByText('Orderbook - BTC')).toBeInTheDocument();
        expect(screen.getByText('Buy Orders')).toBeInTheDocument();
        expect(screen.getByText('Sell Orders')).toBeInTheDocument();
    });

    it('loads and displays buy and sell orders', async () => {
        const mockOrders = [
            { id: 1, symbol: 'BTC', side: 'buy', price: 50000, amount: 0.1 },
            { id: 2, symbol: 'BTC', side: 'buy', price: 49000, amount: 0.2 },
            { id: 3, symbol: 'BTC', side: 'sell', price: 51000, amount: 0.15 },
            { id: 4, symbol: 'BTC', side: 'sell', price: 52000, amount: 0.25 },
        ];

        axios.get = vi.fn().mockResolvedValue({ data: mockOrders });

        render(Orderbook, {
            props: {
                symbol: 'BTC',
            },
        });

        await waitFor(() => {
            expect(axios.get).toHaveBeenCalledWith('/api/orders?symbol=BTC');
        });

        await waitFor(() => {
            expect(screen.getByText('0.1')).toBeInTheDocument();
            expect(screen.getByText('$50000')).toBeInTheDocument();
            expect(screen.getByText('0.15')).toBeInTheDocument();
            expect(screen.getByText('$51000')).toBeInTheDocument();
        }, { timeout: 3000 });
    });

    it('shows "No buy orders" when there are no buy orders', async () => {
        axios.get.mockResolvedValue({
            data: [
                { id: 1, symbol: 'BTC', side: 'sell', price: 51000, amount: 0.1 },
            ],
        });

        render(Orderbook, {
            props: {
                symbol: 'BTC',
            },
        });

        await waitFor(() => {
            expect(screen.getByText('No buy orders')).toBeInTheDocument();
        });
    });

    it('shows "No sell orders" when there are no sell orders', async () => {
        axios.get.mockResolvedValue({
            data: [
                { id: 1, symbol: 'BTC', side: 'buy', price: 50000, amount: 0.1 },
            ],
        });

        render(Orderbook, {
            props: {
                symbol: 'BTC',
            },
        });

        await waitFor(() => {
            expect(screen.getByText('No sell orders')).toBeInTheDocument();
        });
    });

    it('filters orders by side correctly', async () => {
        const mockOrders = [
            { id: 1, symbol: 'BTC', side: 'buy', price: 50000, amount: 0.1 },
            { id: 2, symbol: 'BTC', side: 'sell', price: 51000, amount: 0.2 },
        ];

        axios.get.mockResolvedValue({ data: mockOrders });

        render(Orderbook, {
            props: {
                symbol: 'BTC',
            },
        });

        await waitFor(() => {
            const buySection = screen.getByText('Buy Orders').closest('div');
            const sellSection = screen.getByText('Sell Orders').closest('div');

            expect(buySection).toHaveTextContent('0.1');
            expect(buySection).toHaveTextContent('$50000');
            expect(sellSection).toHaveTextContent('0.2');
            expect(sellSection).toHaveTextContent('$51000');
        });
    });

    it('limits orders to 10 per side', async () => {
        const mockOrders = Array.from({ length: 15 }, (_, i) => ({
            id: i + 1,
            symbol: 'BTC',
            side: 'buy',
            price: 50000 - i * 100,
            amount: 0.1,
        }));

        axios.get.mockResolvedValue({ data: mockOrders });

        render(Orderbook, {
            props: {
                symbol: 'BTC',
            },
        });

        await waitFor(() => {
            const buyOrders = screen.getAllByText(/0.1/);
            // Should only show 10 buy orders
            expect(buyOrders.length).toBeLessThanOrEqual(10);
        });
    });

    it('reloads orderbook when symbol changes', async () => {
        axios.get.mockResolvedValue({ data: [] });

        const { rerender } = render(Orderbook, {
            props: {
                symbol: 'BTC',
            },
        });

        await waitFor(() => {
            expect(axios.get).toHaveBeenCalledWith('/api/orders?symbol=BTC');
        });

        vi.clearAllMocks();

        await rerender({
            symbol: 'ETH',
        });

        await waitFor(() => {
            expect(axios.get).toHaveBeenCalledWith('/api/orders?symbol=ETH');
        });
    });

    it('refreshes orderbook every 2 seconds', async () => {
        axios.get.mockResolvedValue({ data: [] });

        render(Orderbook, {
            props: {
                symbol: 'BTC',
            },
        });

        await waitFor(() => {
            expect(axios.get).toHaveBeenCalledTimes(1);
        });

        vi.advanceTimersByTime(2000);

        await waitFor(() => {
            expect(axios.get).toHaveBeenCalledTimes(2);
        });

        vi.advanceTimersByTime(2000);

        await waitFor(() => {
            expect(axios.get).toHaveBeenCalledTimes(3);
        });
    });

    it('handles API errors gracefully', async () => {
        const consoleErrorSpy = vi.spyOn(console, 'error').mockImplementation(() => {});
        axios.get.mockRejectedValue(new Error('Network error'));

        const { unmount } = render(Orderbook, {
            props: {
                symbol: 'BTC',
            },
        });

        // Advance timers just enough to trigger the initial load (onMounted)
        await vi.advanceTimersByTimeAsync(100);
        await nextTick();

        // Check that error was logged
        expect(consoleErrorSpy).toHaveBeenCalled();
        expect(consoleErrorSpy).toHaveBeenCalledWith(
            'Failed to load orderbook:',
            expect.any(Error)
        );
        
        // Immediately unmount to stop interval before it fires again
        unmount();
        consoleErrorSpy.mockRestore();

        consoleErrorSpy.mockRestore();
    });

    it('clears interval on unmount', async () => {
        axios.get.mockResolvedValue({ data: [] });

        const { unmount } = render(Orderbook, {
            props: {
                symbol: 'BTC',
            },
        });

        await waitFor(() => {
            expect(axios.get).toHaveBeenCalled();
        });

        const clearIntervalSpy = vi.spyOn(global, 'clearInterval');

        unmount();

        expect(clearIntervalSpy).toHaveBeenCalled();

        clearIntervalSpy.mockRestore();
    });
});

