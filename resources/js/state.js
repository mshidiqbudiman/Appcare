import { reactive } from 'vue';
import axios from 'axios';

export const api = axios.create({ headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, withCredentials: true, withXSRFToken: true });
export const auth = reactive({ user: null, ready: false });
export function errorMessage(error) { const body = error.response?.data; return Object.values(body?.errors || {}).flat().join(' ') || body?.message || 'Request failed. Please try again.'; }
