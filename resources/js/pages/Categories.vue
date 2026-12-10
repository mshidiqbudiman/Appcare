<script setup>
import { onMounted, reactive, ref } from 'vue';
import { api, errorMessage } from '../app';
import { useFormValidation } from '../validation';
import Modal from '../components/Modal.vue';
const categories=ref([]),modal=ref(false),editing=ref(null),error=ref(''),notice=ref(''),busy=ref(false),form=reactive({name:'',description:''});
const validation=useFormValidation();
async function load(){try{categories.value=(await api.get('/api/categories')).data.data;}catch(e){error.value=errorMessage(e);}}
function open(category=null){validation.reset();error.value='';editing.value=category;Object.assign(form,{name:category?.name||'',description:category?.description||''});modal.value=true;}
function close(){modal.value=false;validation.reset();error.value='';}
async function save(event){if(!validation.validate(event.target)) return;busy.value=true;error.value='';
  try{if(editing.value) await api.patch(`/api/categories/${editing.value.id}`,form);else await api.post('/api/categories',form);close();notice.value='Category saved.';await load();}
  catch(e){validation.server(e);error.value=errorMessage(e);}finally{busy.value=false;}
}
onMounted(load);
</script>
<template><div><div class="mb-5 flex justify-between"><div><h1 class="page-title">Categories</h1><p class="text-sm text-slate-500">Manage incident classification</p></div><button class="btn-primary" @click="open()">Add category</button></div>
  <p v-if="notice" role="status" class="mb-4 text-emerald-700">{{ notice }}</p><p v-if="error && !modal" role="alert" class="mb-4 text-red-700">{{ error }}</p>
  <div class="table-wrap"><table class="data-table"><thead><tr><th>Name</th><th>Description</th><th>Action</th></tr></thead><tbody><tr v-for="c in categories" :key="c.id" class="border-t"><td class="font-medium">{{ c.name }}</td><td>{{ c.description || '—' }}</td><td><button class="text-blue-700" @click="open(c)">Edit</button></td></tr><tr v-if="!categories.length"><td colspan="3">No categories yet.</td></tr></tbody></table></div>
  <Modal v-if="modal" :title="editing?'Edit category':'Add category'" @close="close"><form class="space-y-4" novalidate @submit.prevent="save" @input="validation.interact($event);error=''">
    <label><span class="label">Name</span><input v-model="form.name" name="name" class="input" required maxlength="255"><span v-if="validation.errors.name" class="text-sm text-red-700">{{ validation.errors.name }}</span></label>
    <label><span class="label">Description</span><textarea v-model="form.description" name="description" class="input"></textarea><span v-if="validation.errors.description" class="text-sm text-red-700">{{ validation.errors.description }}</span></label>
    <p v-if="error && !Object.values(validation.errors).some(Boolean)" role="alert" class="text-sm text-red-700">{{ error }}</p><button class="btn-primary" :disabled="busy">Save category</button>
  </form></Modal>
</div></template>
