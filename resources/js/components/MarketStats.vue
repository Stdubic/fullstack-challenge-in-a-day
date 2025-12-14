<template>
  <div class="bg-white rounded-lg shadow p-6">
    <h2 class="text-xl font-bold mb-4">Market Statistics - {{ symbol }}</h2>
    <div v-if="loading" class="text-center py-8">
      <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-500 mx-auto"></div>
    </div>
    <div v-else-if="stats" class="grid grid-cols-2 md:grid-cols-4 gap-4">
      <div class="p-4 bg-gray-50 rounded">
        <div class="text-sm text-gray-600">Last Price</div>
        <div class="text-2xl font-bold" :class="priceChangeClass">
          ${{ stats.last_price?.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) || 'N/A' }}
        </div>
        <div v-if="stats.price_change_percent !== null" class="text-sm mt-1" :class="priceChangeClass">
          {{ stats.price_change >= 0 ? '+' : '' }}{{ stats.price_change_percent }}%
        </div>
      </div>
      <div class="p-4 bg-gray-50 rounded">
        <div class="text-sm text-gray-600">24h High</div>
        <div class="text-xl font-semibold text-green-600">
          ${{ stats.high?.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) || 'N/A' }}
        </div>
      </div>
      <div class="p-4 bg-gray-50 rounded">
        <div class="text-sm text-gray-600">24h Low</div>
        <div class="text-xl font-semibold text-red-600">
          ${{ stats.low?.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) || 'N/A' }}
        </div>
      </div>
      <div class="p-4 bg-gray-50 rounded">
        <div class="text-sm text-gray-600">24h Volume</div>
        <div class="text-xl font-semibold">
          {{ stats.volume?.toFixed(8) || '0' }} {{ symbol }}
        </div>
        <div class="text-sm text-gray-500 mt-1">
          ${{ stats.volume_usd?.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) || '0' }}
        </div>
      </div>
    </div>
    <div v-else class="text-center py-8 text-gray-500">
      No market data available
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import axios from 'axios';

const props = defineProps({
  symbol: String,
});

const stats = ref(null);
const loading = ref(false);

const priceChangeClass = computed(() => {
  if (!stats.value?.price_change_percent) return 'text-gray-700';
  return stats.value.price_change_percent >= 0 ? 'text-green-600' : 'text-red-600';
});

const loadStats = async () => {
  loading.value = true;
  try {
    const response = await axios.get(`/api/market/stats?symbol=${props.symbol}`);
    stats.value = response.data;
  } catch (error) {
    console.error('Failed to load market stats:', error);
  } finally {
    loading.value = false;
  }
};

watch(() => props.symbol, () => {
  loadStats();
});

onMounted(() => {
  loadStats();
  // Refresh every 5 seconds
  setInterval(loadStats, 5000);
});
</script>

