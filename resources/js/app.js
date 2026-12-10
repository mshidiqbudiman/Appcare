import { createApp } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import App from './App.vue';
import { api, auth } from './state';
export { api, auth, errorMessage } from './state';

const routes = [
  { path: '/login', component: () => import('./pages/Login.vue'), meta: { public: true } },
  { path: '/', component: () => import('./pages/Dashboard.vue') },
  { path: '/tickets', component: () => import('./pages/Tickets.vue') },
  { path: '/tickets/:id', component: () => import('./pages/TicketDetail.vue') },
  { path: '/knowledge', component: () => import('./pages/Knowledge.vue') },
  { path: '/categories', component: () => import('./pages/Categories.vue'), meta: { admin: true } },
  { path: '/reports', component: () => import('./pages/Reports.vue'), meta: { staff: true } },
];
export const router = createRouter({ history: createWebHistory(), routes });
router.beforeEach(async to => {
  if (!auth.ready) { try { auth.user = (await api.get('/api/user')).data.data; } catch { auth.user = null; } auth.ready = true; }
  if (!to.meta.public && !auth.user) return '/login';
  if (to.meta.public && auth.user) return '/';
  if (to.meta.admin && auth.user?.role !== 'admin') return '/';
  if (to.meta.staff && auth.user?.role === 'reporter') return '/tickets';
});
api.interceptors.response.use(response => response, error => { if (error.response?.status === 401 && router.currentRoute.value.path !== '/login') { auth.user = null; router.push('/login'); } return Promise.reject(error); });
createApp(App).use(router).mount('#app');
