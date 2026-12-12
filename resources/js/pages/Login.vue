<script setup>
import { reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { api, auth, errorMessage } from '../app';
import { useFormValidation } from '../validation';
const router=useRouter(), form=reactive({email:'',password:''}), busy=ref(false), error=ref('');
const passwordVisible=ref(false);
const validation=useFormValidation();
async function submit(event){
  if(!validation.validate(event.target)) return;
  busy.value=true;error.value='';
  try{auth.user=(await api.post('/spa/login',form)).data.data;validation.reset();await router.push('/');}
  catch(e){validation.server(e);error.value=errorMessage(e);}
  finally{busy.value=false;}
}
</script>
<template><div class="flex min-h-screen items-center justify-center bg-slate-100 px-4"><div class="card w-full max-w-md p-8">
  <div class="mb-8"><div class="text-3xl font-bold text-[#10243f]">AppCare</div><p class="mt-2 text-sm text-slate-500">Sign in to manage incidents and support work.</p></div>
  <form class="space-y-5" novalidate @submit.prevent="submit" @input="validation.interact($event);error=''">
    <div><label class="label" for="email">Email</label><input id="email" v-model="form.email" name="email" class="input" type="email" autocomplete="username" required><p v-if="validation.errors.email" class="text-sm text-red-700">{{ validation.errors.email }}</p></div>
    <div><label class="label" for="password">Password</label><div class="relative"><input id="password" v-model="form.password" name="password" class="input pr-12" :type="passwordVisible?'text':'password'" autocomplete="current-password" required><button type="button" class="absolute inset-y-0 right-0 flex w-11 items-center justify-center text-slate-500" :aria-label="passwordVisible?'Hide password':'Show password'" :aria-pressed="passwordVisible" @click="passwordVisible=!passwordVisible"><svg v-if="passwordVisible" aria-hidden="true" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3l18 18M10.6 10.6a2 2 0 002.8 2.8M9.9 5.2A10.8 10.8 0 0112 5c5 0 9 4 10 7a12.3 12.3 0 01-3.1 4.5M6.1 6.1A12.3 12.3 0 002 12c1 3 5 7 10 7 1.4 0 2.8-.3 4-.9"/></svg><svg v-else aria-hidden="true" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></button></div><p v-if="validation.errors.password" class="text-sm text-red-700">{{ validation.errors.password }}</p></div>
    <p v-if="error && !Object.values(validation.errors).some(Boolean)" role="alert" class="text-sm text-red-700">{{ error }}</p>
    <button class="btn-primary w-full" :disabled="busy">{{ busy?'Signing in…':'Sign in' }}</button>
  </form>
</div></div></template>
