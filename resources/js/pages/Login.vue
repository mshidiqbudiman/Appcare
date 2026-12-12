<script setup>
import { computed, reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api, auth, loginErrorMessage } from '../app';
import { useFormValidation } from '../validation';
import PasswordInput from '../components/PasswordInput.vue';
const router = useRouter();
const route = useRoute();
const form = reactive({ email: '', password: '' });
const busy = ref(false);
const error = ref('');
const resetSuccess = ref(route.query.reset === '1');
const validation=useFormValidation();
const showError = computed(() => error.value && !Object.values(validation.errors).some(Boolean));
async function submit(event) {
  resetSuccess.value = false;
  if (route.query.reset === '1') await router.replace('/login');
  if (busy.value || !validation.validate(event.target)) return;

  busy.value = true;
  error.value = '';
  try {
    auth.user = (await api.post('/spa/login', form)).data.data;
    validation.reset();
    await router.push('/');
  } catch (requestError) {
    validation.server(requestError);
    error.value = loginErrorMessage(requestError);
  } finally {
    busy.value = false;
  }
}
</script>
<template><div class="flex min-h-screen items-center justify-center bg-slate-100 px-4"><div class="card w-full max-w-md p-8">
  <div class="mb-8"><div class="text-3xl font-bold text-[#10243f]">AppCare</div><p class="mt-2 text-sm text-slate-500">Sign in to manage incidents and support work.</p></div>
  <p v-if="route.query.registered==='1'" role="status" class="mb-5 rounded bg-emerald-50 p-3 text-sm text-emerald-800">Account created. Please sign in.</p>
  <p v-if="resetSuccess" role="status" class="mb-5 rounded bg-emerald-50 p-3 text-sm text-emerald-800">Your password has been reset successfully. Please sign in.</p>
  <form class="space-y-5" novalidate @submit.prevent="submit" @input="validation.interact($event);error=''">
    <div><label class="label" for="email">Email</label><input id="email" v-model="form.email" name="email" class="input" type="email" autocomplete="username" required><p v-if="validation.errors.email" class="text-sm text-red-700">{{ validation.errors.email }}</p></div>
    <div><label class="label" for="password">Password</label><PasswordInput id="password" v-model="form.password" name="password" autocomplete="current-password" required /><p v-if="validation.errors.password" class="text-sm text-red-700">{{ validation.errors.password }}</p><div class="mt-2 flex min-h-5 flex-wrap items-center justify-between gap-x-2 text-sm"><p class="min-w-0 flex-1 break-words text-red-700" :class="{ invisible: !showError }" :role="showError ? 'alert' : undefined">{{ showError ? error : '\u00a0' }}</p><router-link to="/forgot-password" class="shrink-0 font-semibold text-blue-700">Forgot password?</router-link></div></div>
    <button class="btn-primary w-full" :disabled="busy">{{ busy?'Signing in…':'Sign in' }}</button>
  </form>
  <p class="mt-5 text-center text-sm text-slate-600">New to AppCare? <router-link to="/register" class="font-semibold text-blue-700">Sign Up</router-link></p>
</div></div></template>
