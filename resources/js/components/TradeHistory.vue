<template>
  <div class="bg-white rounded-lg shadow p-6">
    <h2 class="text-xl font-bold mb-4">Trade History - {{ symbol }}</h2>
    <div v-if="loading" class="text-center py-8">
      <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-500 mx-auto"></div>
    </div>
    <div v-else-if="trades && trades.length > 0" class="space-y-2 max-h-96 overflow-y-auto">
      <div
        v-for="trade in trades"
        :key="trade.id"
        class="p-3 border rounded flex justify-between items-center"
        :class="trade.side === 'buy' ? 'bg-green-50 border-green-200' : 'bg-red-50 border-red-200'"
      >
        <div class="flex-1">
          <div class="font-medium">
            <span :class="trade.side === 'buy' ? 'text-green-600' : 'text-red-600'">
              {{ trade.side.toUpperCase() }}
            </span>
            {{ trade.amount }} {{ trade.symbol }}
          </div>
          <div class="text-sm text-gray-600">
            @ ${{ trade.price.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
            | {{ formatDate(trade.created_at) }}
          </div>
          <div class="text-xs text-gray-500">
            Fee: ${{ trade.commission.toFixed(2) }}
          </div>
        </div>
        <div class="text-right">
          <div class="font-semibold">
            ${{ trade.total_value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
          </div>
          <div class="text-xs text-gray-500">
            vs {{ trade.counterparty }}
          </div>
        </div>
      </div>
    </div>
    <div v-else class="text-center py-8 text-gray-500">
      No trades yet
    </div>
    <div v-if="pagination && pagination.last_page > 1" class="mt-4 flex justify-center gap-2">
      <button
        @click="loadPage(pagination.current_page - 1)"
        :disabled="pagination.current_page === 1"
        class="px-3 py-1 border rounded disabled:opacity-50"
      >
        Previous
      </button>
      <span class="px-3 py-1">
        Page {{ pagination.current_page }} of {{ pagination.last_page }}
      </span>
      <button
        @click="loadPage(pagination.current_page + 1)"
        :disabled="pagination.current_page === pagination.last_page"
        class="px-3 py-1 border rounded disabled:opacity-50"
      >
        Next
      </button>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted, watch } from 'vue';
import axios from 'axios';

const props = defineProps({
  symbol: String,
});

const trades = ref([]);
const loading = ref(false);
const pagination = ref(null);
const currentPage = ref(1);

const loadTrades = async (page = 1) => {
  loading.value = true;
  try {
    const response = await axios.get(`/api/trades?symbol=${props.symbol}&limit=10&page=${page}`);
    trades.value = response.data.trades;
    pagination.value = response.data.pagination;
    currentPage.value = page;
  } catch (error) {
    console.error('Failed to load trades:', error);
  } finally {
    loading.value = false;
  }
};

const loadPage = (page) => {
  if (page >= 1 && page <= pagination.value.last_page) {
    loadTrades(page);
  }
};

const formatDate = (dateString) => {
  const date = new Date(dateString);
  return date.toLocaleString('en-US', {
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
};

watch(() => props.symbol, () => {
  loadTrades(1);
});

onMounted(() => {
  loadTrades();
});
</script>

