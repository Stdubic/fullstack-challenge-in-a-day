<template>
  <div class="bg-white rounded-lg shadow p-6">
    <h2 class="text-xl font-bold mb-4">Orderbook - {{ symbol }}</h2>
    <div class="grid grid-cols-2 gap-4">
      <div>
        <h3 class="font-semibold mb-2 text-green-600">Buy Orders</h3>
        <div class="space-y-1">
          <div
            v-for="order in buyOrders"
            :key="order.id"
            class="flex justify-between text-sm p-2 bg-green-50 rounded"
          >
            <span>{{ order.amount }}</span>
            <span class="font-medium">${{ order.price }}</span>
          </div>
          <p v-if="buyOrders.length === 0" class="text-sm text-gray-500">No buy orders</p>
        </div>
      </div>
      <div>
        <h3 class="font-semibold mb-2 text-red-600">Sell Orders</h3>
        <div class="space-y-1">
          <div
            v-for="order in sellOrders"
            :key="order.id"
            class="flex justify-between text-sm p-2 bg-red-50 rounded"
          >
            <span>{{ order.amount }}</span>
            <span class="font-medium">${{ order.price }}</span>
          </div>
          <p v-if="sellOrders.length === 0" class="text-sm text-gray-500">No sell orders</p>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted, watch, onUnmounted } from 'vue';
import axios from 'axios';

const props = defineProps({
  symbol: String,
});

const buyOrders = ref([]);
const sellOrders = ref([]);
let intervalId = null;

const loadOrderbook = async () => {
  try {
    const response = await axios.get(`/api/orders?symbol=${props.symbol}`);
    const allOrders = response?.data || [];
    buyOrders.value = allOrders.filter(o => o.side === 'buy').slice(0, 10);
    sellOrders.value = allOrders.filter(o => o.side === 'sell').slice(0, 10);
  } catch (error) {
    console.error('Failed to load orderbook:', error);
    buyOrders.value = [];
    sellOrders.value = [];
  }
};

watch(() => props.symbol, () => {
  loadOrderbook();
});

onMounted(() => {
  loadOrderbook();
  intervalId = setInterval(loadOrderbook, 2000); // Refresh every 2 seconds
});

onUnmounted(() => {
  if (intervalId) {
    clearInterval(intervalId);
  }
});
</script>

