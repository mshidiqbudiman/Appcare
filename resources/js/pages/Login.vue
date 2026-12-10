<script setup>
import { reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { api, auth, errorMessage } from '../app';
import { useFormValidation } from '../validation';
const router=useRouter(), form=reactive({email:'',password:''}), busy=ref(false), error=ref('');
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
    <div><label class="label" for="password">Password</label><input id="password" v-model="form.password" name="password" class="input" type="password" autocomplete="current-password" required><p v-if="validation.errors.password" class="text-sm text-red-700">{{ validation.errors.password }}</p></div>
    <p v-if="error && !Object.values(validation.errors).some(Boolean)" role="alert" class="text-sm text-red-700">{{ error }}</p>
    <button class="btn-primary w-full" :disabled="busy">{{ busy?'Signing in…':'Sign in' }}</button>
  </form>
</div></div></template>
