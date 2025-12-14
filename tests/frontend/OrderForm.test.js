import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/vue';
import OrderForm from '@/components/OrderForm.vue';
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

describe('OrderForm', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        // Ensure axios.post is a mock function
        vi.mocked(axios.post).mockReset();
    });

    it('renders order form with all fields', () => {
        render(OrderForm);

        expect(screen.getByText('Place Limit Order')).toBeInTheDocument();
        expect(screen.getByText('Symbol')).toBeInTheDocument();
        expect(screen.getByText('Side')).toBeInTheDocument();
        expect(screen.getByText('Price (USD)')).toBeInTheDocument();
        expect(screen.getByText('Amount')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: /place order/i })).toBeInTheDocument();
    });

    it('shows total calculation when price and amount are entered', async () => {
        render(OrderForm);

        const priceInput = screen.getByLabelText(/price/i);
        const amountInput = screen.getByLabelText(/amount/i);

        await fireEvent.update(priceInput, '50000');
        await fireEvent.update(amountInput, '0.1');

        await waitFor(() => {
            expect(screen.getByText(/Total:.*5000.00.*USD/)).toBeInTheDocument();
        });
    });

    it('submits buy order successfully', async () => {
        vi.mocked(axios.post).mockResolvedValue({ data: { message: 'Order created' } });
        const { emitted } = render(OrderForm);

        const symbolSelect = screen.getByLabelText(/symbol/i);
        const sideSelect = screen.getByLabelText(/side/i);
        const priceInput = screen.getByLabelText(/price/i);
        const amountInput = screen.getByLabelText(/amount/i);
        const form = priceInput.closest('form');

        await fireEvent.update(symbolSelect, 'BTC');
        await fireEvent.update(sideSelect, 'buy');
        await fireEvent.update(priceInput, '50000');
        await fireEvent.update(amountInput, '0.1');
        await fireEvent.submit(form);

        await waitFor(() => {
            expect(axios.post).toHaveBeenCalledWith('/api/orders', expect.objectContaining({
                symbol: 'BTC',
                side: 'buy',
                price: 50000,
                amount: 0.1,
            }));
        });

        await waitFor(() => {
            expect(emitted('order-placed')).toBeTruthy();
        });
    });

    it('submits sell order successfully', async () => {
        vi.mocked(axios.post).mockResolvedValue({ data: { message: 'Order created' } });
        const { emitted } = render(OrderForm);

        const sideSelect = screen.getByLabelText(/side/i);
        const priceInput = screen.getByLabelText(/price/i);
        const amountInput = screen.getByLabelText(/amount/i);
        const form = priceInput.closest('form');

        await fireEvent.update(sideSelect, 'sell');
        await fireEvent.update(priceInput, '50000');
        await fireEvent.update(amountInput, '0.5');
        await fireEvent.submit(form);

        await waitFor(() => {
            expect(axios.post).toHaveBeenCalledWith('/api/orders', expect.objectContaining({
                symbol: 'BTC',
                side: 'sell',
                price: 50000,
                amount: 0.5,
            }));
        });

        await waitFor(() => {
            expect(emitted('order-placed')).toBeTruthy();
        });
    });

    it('resets form after successful submission', async () => {
        vi.mocked(axios.post).mockResolvedValue({ data: { message: 'Order created' } });
        render(OrderForm);

        const priceInput = screen.getByLabelText(/price/i);
        const amountInput = screen.getByLabelText(/amount/i);
        const form = priceInput.closest('form');

        await fireEvent.update(priceInput, '50000');
        await fireEvent.update(amountInput, '0.1');
        await fireEvent.submit(form);

        await waitFor(() => {
            expect(axios.post).toHaveBeenCalled();
        });

        // After successful submission, form should reset
        await waitFor(() => {
            expect(priceInput.value).toBe('');
        });
    });

    it('shows loading state during submission', async () => {
        let resolvePost;
        const postPromise = new Promise((resolve) => {
            resolvePost = resolve;
        });
        vi.mocked(axios.post).mockReturnValue(postPromise);
        render(OrderForm);

        const priceInput = screen.getByLabelText(/price/i);
        const amountInput = screen.getByLabelText(/amount/i);
        const submitButton = screen.getByRole('button', { name: /place order/i });
        const form = priceInput.closest('form');

        await fireEvent.update(priceInput, '50000');
        await fireEvent.update(amountInput, '0.1');
        await fireEvent.submit(form);

        await waitFor(() => {
            expect(screen.getByText('Placing...')).toBeInTheDocument();
        });
        expect(submitButton).toBeDisabled();

        resolvePost({ data: { message: 'Order created' } });
        await waitFor(() => {
            expect(screen.getByText('Place Order')).toBeInTheDocument();
        });
    });

    it('handles API error and shows alert', async () => {
        vi.mocked(axios.post).mockRejectedValue({
            response: { data: { error: 'Insufficient balance' } },
        });
        render(OrderForm);

        const priceInput = screen.getByLabelText(/price/i);
        const amountInput = screen.getByLabelText(/amount/i);
        const form = priceInput.closest('form');

        await fireEvent.update(priceInput, '50000');
        await fireEvent.update(amountInput, '0.1');
        await fireEvent.submit(form);

        await waitFor(() => {
            expect(mockToast.error).toHaveBeenCalledWith('Insufficient balance', expect.any(Object));
        });
    });

    it('disables submit button when loading', async () => {
        let resolvePost;
        const postPromise = new Promise((resolve) => {
            resolvePost = resolve;
        });
        vi.mocked(axios.post).mockReturnValue(postPromise);
        render(OrderForm);

        const priceInput = screen.getByLabelText(/price/i);
        const amountInput = screen.getByLabelText(/amount/i);
        const submitButton = screen.getByRole('button', { name: /place order/i });
        const form = priceInput.closest('form');

        await fireEvent.update(priceInput, '50000');
        await fireEvent.update(amountInput, '0.1');
        await fireEvent.submit(form);

        await waitFor(() => {
            expect(submitButton).toBeDisabled();
        });

        resolvePost({ data: { message: 'Order created' } });
        await waitFor(() => {
            expect(submitButton).not.toBeDisabled();
        });
    });
});
