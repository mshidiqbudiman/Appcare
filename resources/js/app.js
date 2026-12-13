import { createApp } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import App from './App.vue';
import { api, auth } from './state';
export { api, auth, errorMessage, loginErrorMessage } from './state';

const routes = [
  { path: '/login', component: () => import('./pages/Login.vue'), meta: { public: true } },
  { path: '/register', component: () => import('./pages/Register.vue'), meta: { public: true } },
  { path: '/forgot-password', component: () => import('./pages/ForgotPassword.vue'), meta: { public: true } },
  { path: '/verify-otp', component: () => import('./pages/VerifyOtp.vue'), meta: { public: true } },
  { path: '/reset-password', component: () => import('./pages/ResetPassword.vue'), meta: { public: true } },
  { path: '/', component: () => import('./pages/Dashboard.vue') },
  { path: '/tickets', component: () => import('./pages/Tickets.vue') },
  { path: '/tickets/:id', component: () => import('./pages/TicketDetail.vue') },
  { path: '/knowledge', component: () => import('./pages/Knowledge.vue') },
  { path: '/categories', component: () => import('./pages/Categories.vue'), meta: { admin: true } },
  { path: '/reports', component: () => import('./pages/Reports.vue'), meta: { staff: true } },
  { path: '/users', component: () => import('./pages/Users.vue'), meta: { admin: true } },
];
export const router = createRouter({ history: createWebHistory(), routes });
router.beforeEach(async to => {
  if (!auth.ready) { try { auth.user = (await api.get('/api/user')).data.data; } catch { auth.user = null; } auth.ready = true; }
  if (!to.meta.public && !auth.user) return '/login';
  if (to.meta.public && auth.user) return '/';
  if (to.meta.admin && !auth.user?.roles?.includes('admin')) return '/';
  if (to.meta.staff && !auth.user?.roles?.some(role => ['admin','support'].includes(role))) return '/tickets';
});
api.interceptors.response.use(response => response, error => { if (auth.ready && error.config?.url !== '/spa/login' && (error.response?.status === 401 || (error.response?.status === 403 && error.response?.data?.message === 'Account is inactive.')) && !router.currentRoute.value.meta.public) { auth.user = null; router.push('/login'); } return Promise.reject(error); });
const application = createApp(App).use(router);
router.isReady().then(() => application.mount('#app'));
