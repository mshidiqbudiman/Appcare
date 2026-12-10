<script setup>
import { onMounted, reactive, ref, watch } from 'vue';
import { api, errorMessage } from '../app';
import { useFormValidation } from '../validation';
import Badge from '../components/Badge.vue';
import Pagination from '../components/Pagination.vue';
import Modal from '../components/Modal.vue';
const tickets=ref(null), categories=ref([]), loading=ref(false), listError=ref(''), formError=ref(''), notice=ref(''), modal=ref(false), saving=ref(false), page=ref(1);
const filters=reactive({search:'',status:'',priority:'',category_id:''}), form=reactive({title:'',description:'',category_id:'',priority:'medium'});
const validation=useFormValidation();
let requestId=0;
async function load(){
  const current=++requestId; loading.value=true; listError.value='';
  const params={page:page.value};
  for(const [key,value] of Object.entries(filters)) if(value!==null && value!==undefined && String(value).trim()!=='') params[key]=value;
  try { const result=(await api.get('/api/tickets',{params})).data.data; if(current===requestId) tickets.value=result; }
  catch(e){if(current===requestId){tickets.value=null;listError.value=errorMessage(e);}}
  finally{if(current===requestId) loading.value=false;}
}
function open(){validation.reset();formError.value='';modal.value=true;}
function close(){modal.value=false;validation.reset();formError.value='';}
async function create(event){
  if(!validation.validate(event.target)) return;
  saving.value=true;formError.value='';
  try{await api.post('/api/tickets',form);close();Object.assign(form,{title:'',description:'',category_id:'',priority:'medium'});notice.value='Ticket created.';page.value=1;await load();}
  catch(e){validation.server(e);formError.value=errorMessage(e);}
  finally{saving.value=false;}
}
onMounted(async()=>{try{categories.value=(await api.get('/api/categories')).data.data;}catch(e){listError.value=errorMessage(e);}load();});
watch(filters,()=>{page.value=1;load();});
</script>
<template><div>
  <div class="mb-5 flex items-center justify-between"><div><h1 class="page-title">Tickets</h1><p class="text-sm text-slate-500">Search and manage incidents</p></div><button class="btn-primary" @click="open">Create ticket</button></div>
  <p v-if="notice" role="status" class="mb-4 rounded bg-emerald-50 p-3 text-sm text-emerald-800">{{ notice }}</p>
  <div class="card mb-5 grid gap-3 md:grid-cols-4">
    <label><span class="label">Search</span><input v-model="filters.search" class="input" placeholder="Number or title"></label>
    <label><span class="label">Status</span><select v-model="filters.status" class="input"><option value="">All statuses</option><option v-for="s in ['open','in_progress','resolved','closed']" :key="s" :value="s">{{ s.replace('_',' ') }}</option></select></label>
    <label><span class="label">Priority</span><select v-model="filters.priority" class="input"><option value="">All priorities</option><option v-for="p in ['low','medium','high','critical']" :key="p" :value="p">{{ p }}</option></select></label>
    <label><span class="label">Category</span><select v-model="filters.category_id" class="input"><option value="">All categories</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option></select></label>
  </div>
  <p v-if="loading" class="card" role="status">Loading tickets…</p>
  <p v-else-if="listError" class="card text-red-700" role="alert">{{ listError }}</p>
  <template v-else-if="tickets">
    <div class="table-wrap"><table class="data-table"><thead><tr><th>Number</th><th>Title</th><th>Category</th><th>Priority</th><th>Status</th><th>Reporter</th><th>Assigned to</th><th>Created</th></tr></thead><tbody>
      <tr v-for="t in tickets.data" :key="t.id" class="border-t"><td><router-link class="font-semibold text-blue-700" :to="`/tickets/${t.id}`">{{ t.ticket_number }}</router-link></td><td>{{ t.title }}</td><td>{{ t.category?.name }}</td><td><Badge :value="t.priority" /></td><td><Badge :value="t.status" /></td><td>{{ t.reporter?.name }}</td><td>{{ t.assignee?.name || 'Unassigned' }}</td><td>{{ new Date(t.created_at).toLocaleDateString() }}</td></tr>
      <tr v-if="!tickets.data.length"><td colspan="8" class="text-center text-slate-500">No tickets found.</td></tr>
    </tbody></table></div><Pagination :page="tickets.current_page" :last="tickets.last_page" @change="page=$event;load()" />
  </template>
  <Modal v-if="modal" title="Create ticket" @close="close"><form class="space-y-4" novalidate @submit.prevent="create" @input="validation.interact($event);formError=''" @change="validation.interact($event);formError=''">
    <label><span class="label">Title</span><input v-model="form.title" name="title" class="input" required maxlength="255"><span v-if="validation.errors.title" class="text-sm text-red-700">{{ validation.errors.title }}</span></label>
    <label><span class="label">Category</span><select v-model="form.category_id" name="category_id" class="input" required><option value="">Select category</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option></select><span v-if="validation.errors.category_id" class="text-sm text-red-700">{{ validation.errors.category_id }}</span></label>
    <label><span class="label">Priority</span><select v-model="form.priority" name="priority" class="input" required><option v-for="p in ['low','medium','high','critical']" :key="p" :value="p">{{ p }}</option></select><span v-if="validation.errors.priority" class="text-sm text-red-700">{{ validation.errors.priority }}</span></label>
    <label><span class="label">Description</span><textarea v-model="form.description" name="description" class="input" rows="5" required></textarea><span v-if="validation.errors.description" class="text-sm text-red-700">{{ validation.errors.description }}</span></label>
    <p v-if="formError && !Object.values(validation.errors).some(Boolean)" role="alert" class="text-sm text-red-700">{{ formError }}</p><button class="btn-primary" :disabled="saving">{{ saving?'Creating…':'Create ticket' }}</button>
  </form></Modal>
</div></template>
