<template>
  <div class="bg-white rounded-lg shadow p-6">
    <h2 class="text-xl font-bold mb-4">Wallet & Orders</h2>
    
    <!-- Balance -->
    <div class="mb-6">
      <h3 class="font-semibold mb-2">USD Balance</h3>
      <p class="text-2xl font-bold">${{ parseFloat(profile?.balance || 0).toFixed(2) }}</p>
    </div>

    <!-- Assets -->
    <div class="mb-6">
      <h3 class="font-semibold mb-2">Assets</h3>
      <div v-if="profile?.assets?.length" class="space-y-2">
        <div
          v-for="asset in profile.assets"
          :key="asset.symbol"
          class="flex justify-between p-2 bg-gray-50 rounded"
        >
          <span class="font-medium">{{ asset.symbol }}</span>
          <div class="text-right">
            <div>Available: {{ asset.available }}</div>
            <div class="text-sm text-gray-500">Locked: {{ asset.locked_amount }}</div>
          </div>
        </div>
      </div>
      <p v-else class="text-gray-500">No assets</p>
    </div>

    <!-- Orders -->
    <div>
      <h3 class="font-semibold mb-2">Orders</h3>
      <div class="space-y-2 max-h-64 overflow-y-auto">
        <div
          v-for="order in orders"
          :key="order.id"
          class="p-3 border rounded flex justify-between items-center"
        >
          <div>
            <div class="font-medium">
              {{ order.side.toUpperCase() }} {{ order.amount }} {{ order.symbol }}
            </div>
            <div class="text-sm text-gray-500">
              @ ${{ order.price }} | {{ getStatusText(order.status) }}
            </div>
          </div>
          <button
            v-if="order.status === 1"
            @click="cancelOrder(order.id)"
            class="px-3 py-1 bg-red-500 text-white text-sm rounded hover:bg-red-600"
          >
            Cancel
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { defineProps, defineEmits } from 'vue';
import axios from 'axios';
import { useToast } from 'vue-toastification';

const props = defineProps({
  profile: Object,
  orders: Array,
  selectedSymbol: String,
});

const emit = defineEmits(['symbol-changed', 'order-cancelled']);
const toast = useToast();

const getStatusText = (status) => {
  const statusMap = {
    1: 'Open',
    2: 'Filled',
    3: 'Cancelled',
  };
  return statusMap[status] || 'Unknown';
};

const cancelOrder = async (orderId) => {
  try {
    await axios.post(`/api/orders/${orderId}/cancel`);
    toast.success('Order cancelled successfully', {
      timeout: 3000,
    });
    emit('order-cancelled');
  } catch (error) {
    toast.error('Failed to cancel order', {
      timeout: 5000,
    });
  }
};
</script>

