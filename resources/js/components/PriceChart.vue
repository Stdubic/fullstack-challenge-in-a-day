<template>
  <div class="bg-white rounded-lg shadow p-6">
    <div class="flex justify-between items-center mb-4">
      <h2 class="text-xl font-bold">Price Chart - {{ symbol }}</h2>
      <div class="flex gap-2">
        <button
          v-for="interval in intervals"
          :key="interval.value"
          @click="selectedInterval = interval.value; loadData()"
          :class="[
            'px-3 py-1 rounded text-sm',
            selectedInterval === interval.value
              ? 'bg-blue-500 text-white'
              : 'bg-gray-200 text-gray-700 hover:bg-gray-300'
          ]"
        >
          {{ interval.label }}
        </button>
      </div>
    </div>
    <div v-if="loading" class="text-center py-8">
      <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-500 mx-auto"></div>
    </div>
    <div v-else-if="chartData" class="relative" style="height: 400px;">
      <Line
        :data="chartData"
        :options="chartOptions"
      />
    </div>
    <div v-else class="text-center py-8 text-gray-500">
      No price data available
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import { Line } from 'vue-chartjs';
import {
  Chart as ChartJS,
  CategoryScale,
  LinearScale,
  PointElement,
  LineElement,
  Title,
  Tooltip,
  Legend,
  Filler,
} from 'chart.js';
import axios from 'axios';

ChartJS.register(
  CategoryScale,
  LinearScale,
  PointElement,
  LineElement,
  Title,
  Tooltip,
  Legend,
  Filler
);

const props = defineProps({
  symbol: String,
});

const loading = ref(false);
const priceData = ref([]);
const selectedInterval = ref('1h');

const intervals = [
  { value: '1m', label: '1m' },
  { value: '5m', label: '5m' },
  { value: '15m', label: '15m' },
  { value: '1h', label: '1h' },
  { value: '4h', label: '4h' },
  { value: '24h', label: '24h' },
];

const chartData = computed(() => {
  if (!priceData.value || priceData.value.length === 0) {
    return null;
  }

  return {
    labels: priceData.value.map(item => {
      const date = new Date(item.time);
      return date.toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
      });
    }),
    datasets: [
      {
        label: 'Price',
        data: priceData.value.map(item => item.close),
        borderColor: 'rgb(59, 130, 246)',
        backgroundColor: 'rgba(59, 130, 246, 0.1)',
        fill: true,
        tension: 0.4,
        pointRadius: 2,
        pointHoverRadius: 4,
      },
      {
        label: 'High',
        data: priceData.value.map(item => item.high),
        borderColor: 'rgb(34, 197, 94)',
        backgroundColor: 'transparent',
        borderWidth: 1,
        pointRadius: 0,
        borderDash: [5, 5],
      },
      {
        label: 'Low',
        data: priceData.value.map(item => item.low),
        borderColor: 'rgb(239, 68, 68)',
        backgroundColor: 'transparent',
        borderWidth: 1,
        pointRadius: 0,
        borderDash: [5, 5],
      },
    ],
  };
});

const chartOptions = {
  responsive: true,
  maintainAspectRatio: false,
  plugins: {
    legend: {
      display: true,
      position: 'top',
    },
    tooltip: {
      mode: 'index',
      intersect: false,
      callbacks: {
        label: function(context) {
          return `${context.dataset.label}: $${context.parsed.y.toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
          })}`;
        },
      },
    },
  },
  scales: {
    y: {
      beginAtZero: false,
      ticks: {
        callback: function(value) {
          return '$' + value.toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
          });
        },
      },
    },
  },
  interaction: {
    mode: 'nearest',
    axis: 'x',
    intersect: false,
  },
};

const loadData = async () => {
  loading.value = true;
  try {
    const response = await axios.get(
      `/api/market/price-history?symbol=${props.symbol}&interval=${selectedInterval.value}&limit=100`
    );
    priceData.value = response.data.data || [];
  } catch (error) {
    console.error('Failed to load price history:', error);
    priceData.value = [];
  } finally {
    loading.value = false;
  }
};

watch(() => props.symbol, () => {
  loadData();
});

onMounted(() => {
  loadData();
  // Refresh every 30 seconds
  setInterval(loadData, 30000);
});
</script>

