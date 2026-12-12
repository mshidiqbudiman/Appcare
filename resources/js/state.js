import { reactive } from 'vue';
import axios from 'axios';

export const api = axios.create({ headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, withCredentials: true, withXSRFToken: true });
export const auth = reactive({ user: null, ready: false });
export function loginErrorMessage(error) {
  return error.response?.status === 401
    ? 'Incorrect email or password.'
    : errorMessage(error);
}
export function errorMessage(error) {
  const status=error.response?.status;
  const body=error.response?.data;
  if(status===422){const messages=Object.values(body?.errors || {}).flat().filter(value=>typeof value==='string');return messages.join(' ') || 'Please check the highlighted fields.';}
  if(status===401) return 'Please sign in to continue.';
  if(status===403) return body?.message==='Account is inactive.'?'Account is inactive.':'You do not have permission to do that.';
  if(status===404) return 'The requested resource was not found.';
  if(status===429) return 'Too many requests. Please try again later.';
  if(status===419) return 'Session expired. Please refresh and try again.';
  if(status===409 && typeof body?.message==='string') return body.message;
  if(status) return 'Something went wrong. Please try again later.';
  return 'Request failed. Please try again.';
}
