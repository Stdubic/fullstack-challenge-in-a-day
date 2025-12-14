<template>
  <div class="min-h-screen bg-gray-100">
    <nav class="bg-white shadow">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
          <div class="flex items-center">
            <h1 class="text-xl font-bold">Trading Platform</h1>
          </div>
          <div v-if="authenticated" class="flex items-center space-x-4">
            <span v-if="user">{{ user.name }}</span>
            <button
              @click="logout"
              class="px-4 py-2 bg-red-500 text-white rounded hover:bg-red-600"
            >
              Logout
            </button>
          </div>
        </div>
      </div>
    </nav>

    <div v-if="!authenticated" class="flex items-center justify-center min-h-screen">
      <div class="bg-white p-8 rounded-lg shadow-md w-full max-w-md">
        <h2 class="text-2xl font-bold mb-6">Login</h2>
        <form @submit.prevent="login" class="space-y-4">
          <div>
            <label for="email" class="block text-sm font-medium mb-1">Email</label>
            <input
              id="email"
              v-model="loginForm.email"
              type="email"
              required
              class="w-full px-3 py-2 border rounded"
            />
          </div>
          <div>
            <label for="password" class="block text-sm font-medium mb-1">Password</label>
            <input
              id="password"
              v-model="loginForm.password"
              type="password"
              required
              class="w-full px-3 py-2 border rounded"
            />
          </div>
          <button
            type="submit"
            class="w-full px-4 py-2 bg-blue-500 text-white rounded hover:bg-blue-600"
          >
            Login
          </button>
        </form>
      </div>
    </div>

    <div v-else class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
      <!-- Market Stats -->
      <MarketStats :symbol="selectedSymbol" class="mb-8" />

      <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
        <!-- Order Form -->
        <OrderForm @order-placed="handleOrderPlaced" />

        <!-- Wallet & Orders -->
        <WalletOverview
          :profile="profile"
          :orders="orders"
          :selected-symbol="selectedSymbol"
          @symbol-changed="selectedSymbol = $event"
          @order-cancelled="handleOrderCancelled"
        />
      </div>

      <!-- Price Chart -->
      <PriceChart :symbol="selectedSymbol" class="mt-8" />

      <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mt-8">
        <!-- Orderbook -->
        <Orderbook
          :symbol="selectedSymbol"
        />

        <!-- Trade History -->
        <TradeHistory
          :symbol="selectedSymbol"
        />
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted, onUnmounted } from 'vue';
import axios from 'axios';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { useToast } from 'vue-toastification';
import OrderForm from './components/OrderForm.vue';
import WalletOverview from './components/WalletOverview.vue';
import Orderbook from './components/Orderbook.vue';
import MarketStats from './components/MarketStats.vue';
import TradeHistory from './components/TradeHistory.vue';
import PriceChart from './components/PriceChart.vue';

window.Pusher = Pusher;

const toast = useToast();
const authenticated = ref(false);
const user = ref(null);
const profile = ref(null);
const orders = ref([]);
const selectedSymbol = ref('BTC');
let echo = null;

const loginForm = ref({
  email: '',
  password: '',
});

const checkAuth = async () => {
  try {
    const response = await axios.get('/api/profile');
    profile.value = response.data;
    user.value = { name: response.data.name || 'User', id: response.data.user_id || response.data.id };
    authenticated.value = true;
    await loadOrders();
    setupBroadcasting();
  } catch (error) {
    console.error('Auth check failed:', error);
    authenticated.value = false;
  }
};

const login = async () => {
  try {
    await axios.get('/sanctum/csrf-cookie');
    await axios.post('/login', loginForm.value);
    await checkAuth();
  } catch (error) {
    const errorMessage = error.response?.data?.message || 'Invalid credentials';
    toast.error(errorMessage, { timeout: 5000 });
  }
};

const logout = async () => {
  try {
    // Refresh CSRF token before logout
    await axios.get('/sanctum/csrf-cookie');
    await axios.post('/logout');
    authenticated.value = false;
    user.value = null;
    profile.value = null;
    orders.value = [];
    if (echo) {
      echo.disconnect();
    }
  } catch (error) {
    console.error('Logout error:', error);
    // Force logout on client side even if server request fails
    authenticated.value = false;
    user.value = null;
    profile.value = null;
    orders.value = [];
  }
};

const loadProfile = async () => {
  try {
    const response = await axios.get('/api/profile');
    profile.value = response.data;
  } catch (error) {
    console.error('Failed to load profile:', error);
  }
};

const loadOrders = async () => {
  try {
    const response = await axios.get('/api/orders?my_orders=1');
    orders.value = response.data;
  } catch (error) {
    console.error('Failed to load orders:', error);
  }
};

const setupBroadcasting = () => {
  if (!profile.value?.user_id) return;
  
  const pusherKey = import.meta.env.VITE_PUSHER_APP_KEY;
  const pusherCluster = import.meta.env.VITE_PUSHER_APP_CLUSTER;
  
  // Skip broadcasting setup if Pusher is not configured
  if (!pusherKey || !pusherCluster) {
    console.warn('Pusher not configured - real-time updates disabled');
    return;
  }
  
  try {
    echo = new Echo({
      broadcaster: 'pusher',
      key: pusherKey,
      cluster: pusherCluster,
      forceTLS: true,
      authEndpoint: '/broadcasting/auth',
      auth: {
        headers: {
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
        },
      },
    });

    const userId = profile.value.user_id;
    echo.private(`private-user.${userId}`)
      .listen('.order.matched', (data) => {
        handleOrderMatched(data);
      });
  } catch (error) {
    console.warn('Failed to setup broadcasting:', error);
  }
};

const handleOrderMatched = (data) => {
  loadProfile();
  loadOrders();
  toast.success(
    `Order matched! ${data.trade.amount} ${data.trade.symbol} @ $${data.trade.price.toLocaleString()}`,
    {
      timeout: 8000,
    }
  );
};

const handleOrderPlaced = () => {
  loadProfile();
  loadOrders();
};

const handleOrderCancelled = () => {
  loadProfile();
  loadOrders();
};

onMounted(() => {
  checkAuth();
});

onUnmounted(() => {
  if (echo) {
    echo.disconnect();
  }
});
</script>

