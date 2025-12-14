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

describe('OrderForm Edge Cases', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        vi.mocked(axios.post).mockReset();
    });

    it('handles very large price values', async () => {
        vi.mocked(axios.post).mockResolvedValue({ data: { message: 'Order created' } });
        render(OrderForm);

        const priceInput = screen.getByLabelText(/price/i);
        const amountInput = screen.getByLabelText(/amount/i);
        const form = priceInput.closest('form');

        await fireEvent.update(priceInput, '999999999');
        await fireEvent.update(amountInput, '0.00000001');
        await fireEvent.submit(form);

        await waitFor(() => {
            expect(axios.post).toHaveBeenCalled();
        });
    });

    it('handles very small amount values', async () => {
        vi.mocked(axios.post).mockResolvedValue({ data: { message: 'Order created' } });
        render(OrderForm);

        const priceInput = screen.getByLabelText(/price/i);
        const amountInput = screen.getByLabelText(/amount/i);
        const form = priceInput.closest('form');

        await fireEvent.update(priceInput, '50000');
        await fireEvent.update(amountInput, '0.00000001');
        await fireEvent.submit(form);

        await waitFor(() => {
            expect(axios.post).toHaveBeenCalled();
        });
    });

    it('calculates total correctly with decimal prices', async () => {
        render(OrderForm);

        const priceInput = screen.getByLabelText(/price/i);
        const amountInput = screen.getByLabelText(/amount/i);

        await fireEvent.update(priceInput, '50000.12345678');
        await fireEvent.update(amountInput, '0.12345678');

        await waitFor(() => {
            const total = 50000.12345678 * 0.12345678;
            expect(screen.getByText(new RegExp(`Total:.*${total.toFixed(2)}.*USD`))).toBeInTheDocument();
        });
    });

    it('handles network timeout gracefully', async () => {
        vi.mocked(axios.post).mockRejectedValue({
            code: 'ECONNABORTED',
            message: 'timeout of 5000ms exceeded',
        });
        render(OrderForm);

        const priceInput = screen.getByLabelText(/price/i);
        const amountInput = screen.getByLabelText(/amount/i);
        const form = priceInput.closest('form');

        await fireEvent.update(priceInput, '50000');
        await fireEvent.update(amountInput, '0.1');
        await fireEvent.submit(form);

        await waitFor(() => {
            expect(mockToast.error).toHaveBeenCalled();
        });
    });

    it('handles server error response', async () => {
        vi.mocked(axios.post).mockRejectedValue({
            response: {
                status: 500,
                data: { error: 'Internal server error' },
            },
        });
        render(OrderForm);

        const priceInput = screen.getByLabelText(/price/i);
        const amountInput = screen.getByLabelText(/amount/i);
        const form = priceInput.closest('form');

        await fireEvent.update(priceInput, '50000');
        await fireEvent.update(amountInput, '0.1');
        await fireEvent.submit(form);

        await waitFor(() => {
            expect(mockToast.error).toHaveBeenCalled();
        });
    });

    it('does not submit when form is empty', async () => {
        vi.mocked(axios.post).mockResolvedValue({ data: { message: 'Order created' } });
        render(OrderForm);

        const submitButton = screen.getByRole('button', { name: /place order/i });
        await fireEvent.click(submitButton);

        // HTML5 validation should prevent submission
        // Wait a bit and verify axios was not called
        await new Promise(r => setTimeout(r, 100));
        expect(axios.post).not.toHaveBeenCalled();
    });

    it('updates total calculation in real-time', async () => {
        render(OrderForm);

        const priceInput = screen.getByLabelText(/price/i);
        const amountInput = screen.getByLabelText(/amount/i);

        await fireEvent.update(priceInput, '10000');
        await fireEvent.update(amountInput, '0.5');

        await waitFor(() => {
            expect(screen.getByText(/Total:.*5000.00.*USD/)).toBeInTheDocument();
        });

        await fireEvent.update(priceInput, '20000');

        await waitFor(() => {
            expect(screen.getByText(/Total:.*10000.00.*USD/)).toBeInTheDocument();
        });
    });
});
