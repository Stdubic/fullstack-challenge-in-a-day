<template>
  <div class="bg-white rounded-lg shadow p-6">
    <h2 class="text-xl font-bold mb-4">Place Limit Order</h2>
    <form @submit.prevent="submitOrder" class="space-y-4">
      <div>
        <label for="symbol" class="block text-sm font-medium mb-1">Symbol</label>
        <select id="symbol" v-model="form.symbol" required class="w-full px-3 py-2 border rounded">
          <option value="BTC">BTC</option>
          <option value="ETH">ETH</option>
        </select>
      </div>
      <div>
        <label for="side" class="block text-sm font-medium mb-1">Side</label>
        <select id="side" v-model="form.side" required class="w-full px-3 py-2 border rounded">
          <option value="buy">Buy</option>
          <option value="sell">Sell</option>
        </select>
      </div>
      <div>
        <label for="price" class="block text-sm font-medium mb-1">Price (USD)</label>
        <input
          id="price"
          v-model.number="form.price"
          type="number"
          step="0.01"
          required
          class="w-full px-3 py-2 border rounded"
        />
      </div>
      <div>
        <label for="amount" class="block text-sm font-medium mb-1">Amount</label>
        <input
          id="amount"
          v-model.number="form.amount"
          type="number"
          step="0.00000001"
          required
          class="w-full px-3 py-2 border rounded"
        />
      </div>
      <div v-if="form.price && form.amount" class="text-sm text-gray-600">
        Total: {{ (form.price * form.amount).toFixed(2) }} USD
      </div>
      <button
        type="submit"
        :disabled="loading"
        class="w-full px-4 py-2 bg-blue-500 text-white rounded hover:bg-blue-600 disabled:opacity-50"
      >
        {{ loading ? 'Placing...' : 'Place Order' }}
      </button>
    </form>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import axios from 'axios';
import { useToast } from 'vue-toastification';

const emit = defineEmits(['order-placed']);
const toast = useToast();

const form = ref({
  symbol: 'BTC',
  side: 'buy',
  price: '',
  amount: '',
});

const loading = ref(false);

const submitOrder = async () => {
  loading.value = true;
  try {
    const response = await axios.post('/api/orders', form.value);
    toast.success('Order placed successfully!', {
      timeout: 3000,
    });
    emit('order-placed');
    form.value = {
      symbol: 'BTC',
      side: 'buy',
      price: '',
      amount: '',
    };
  } catch (error) {
    const errorMessage = error.response?.data?.error || error.response?.data?.message || 'Failed to place order';
    toast.error(errorMessage, {
      timeout: 5000,
    });
  } finally {
    loading.value = false;
  }
};
</script>

