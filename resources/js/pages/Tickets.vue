<script setup>
import { onMounted, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { api, auth, errorMessage } from '../app';
import { formatDateTime } from '../dateFormat';
import { useFormValidation } from '../validation';
import Badge from '../components/Badge.vue';
import Pagination from '../components/Pagination.vue';
import Modal from '../components/Modal.vue';
const route=useRoute();
const tickets=ref(null), categories=ref([]), loading=ref(false), listError=ref(''), formError=ref(''), notice=ref(''), modal=ref(false), saving=ref(false), page=ref(1);
const cancelTarget=ref(null), cancelReason=ref(''), cancelError=ref(''), cancelling=ref(false);
const categoriesLoading=ref(false), categoryError=ref('');
const statuses=['open','in_progress','resolved','closed','cancelled'];
const filters=reactive({search:'',status:statuses.includes(route.query.status)?route.query.status:'',priority:'',category_id:''}), form=reactive({title:'',description:'',category_id:'',priority:'medium'});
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
async function loadCategories(){
  categoriesLoading.value=true; categoryError.value='';
  try {
    const result=(await api.get('/api/categories')).data.data;
    if(!Array.isArray(result)) throw new Error('Invalid category response.');
    categories.value=result;
    if(!result.length) categoryError.value='No categories are available. Ask an administrator to add one.';
  } catch(e) { categories.value=[]; categoryError.value=errorMessage(e); }
  finally { categoriesLoading.value=false; }
}
function open(){validation.reset();formError.value='';modal.value=true;loadCategories();}
function close(){modal.value=false;validation.reset();formError.value='';}
function selectCategory(event){form.category_id=event.target.value;validation.interact(event);formError.value='';}
async function create(event){
  if(!validation.validate(event.target)) return;
  if(!categories.value.some(category=>String(category.id)===form.category_id)){validation.errors.category_id='Please select a valid category.';return;}
  saving.value=true;formError.value='';
  try{await api.post('/api/tickets',{...form,category_id:Number(form.category_id)});close();Object.assign(form,{title:'',description:'',category_id:'',priority:'medium'});notice.value='Ticket created.';page.value=1;await load();}
  catch(e){validation.server(e);formError.value=errorMessage(e);}
  finally{saving.value=false;}
}
onMounted(()=>{loadCategories();load();});
watch(filters,()=>{page.value=1;load();});
watch(()=>route.query.status,status=>{const next=statuses.includes(status)?status:'';if(filters.status!==next) filters.status=next;});
function canCancel(ticket){return auth.user?.role==='reporter' && ticket.reporter_id===auth.user.id && ['open','in_progress'].includes(ticket.status);}
function openCancel(ticket){cancelTarget.value=ticket;cancelReason.value='';cancelError.value='';}
function closeCancel(){if(cancelling.value)return;cancelTarget.value=null;cancelReason.value='';cancelError.value='';}
async function cancelTicket(){if(cancelling.value || !cancelTarget.value)return;const reason=cancelReason.value.trim();if(reason.length<3){cancelError.value='Please enter a cancellation reason of at least 3 characters.';return;}cancelling.value=true;cancelError.value='';try{await api.patch(`/api/tickets/${cancelTarget.value.id}/cancel`,{reason});cancelTarget.value=null;notice.value='Ticket cancelled.';await load();}catch(e){cancelError.value=e.response?.data?.errors?.reason?.[0]||errorMessage(e);await load();}finally{cancelling.value=false;}}
</script>
<template><div>
  <div class="mb-5 flex flex-wrap items-center justify-between gap-3"><div><h1 class="page-title">Tickets</h1><p class="text-sm text-slate-500">Search and manage incidents</p></div><button class="btn-primary" @click="open">Create ticket</button></div>
  <p v-if="notice" role="status" class="mb-4 rounded bg-emerald-50 p-3 text-sm text-emerald-800">{{ notice }}</p>
  <div class="card mb-5 grid gap-3 md:grid-cols-4">
    <label><span class="label">Search</span><input v-model="filters.search" class="input" placeholder="Number or title"></label>
    <label><span class="label">Status</span><select v-model="filters.status" class="input"><option value="">All statuses</option><option v-for="s in statuses" :key="s" :value="s">{{ s.replace('_',' ') }}</option></select></label>
    <label><span class="label">Priority</span><select v-model="filters.priority" class="input"><option value="">All priorities</option><option v-for="p in ['low','medium','high','critical']" :key="p" :value="p">{{ p }}</option></select></label>
    <label><span class="label">Category</span><select v-model="filters.category_id" class="input"><option value="">All categories</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option></select></label>
  </div>
  <p v-if="loading" class="card" role="status">Loading tickets…</p>
  <p v-else-if="listError" class="card text-red-700" role="alert">{{ listError }}</p>
  <template v-else-if="tickets">
    <p class="mb-3 text-sm text-slate-600">Showing {{ tickets.from ?? 0 }}–{{ tickets.to ?? 0 }} of {{ tickets.total }} tickets<span v-if="Object.values(filters).some(Boolean)"> ({{ tickets.total }} filtered from {{ tickets.overall_total }} total)</span></p>
    <div class="table-wrap max-w-full"><table class="data-table"><thead><tr><th>No.</th><th>Created At (WIB)</th><th>Ticket ID</th><th>Title</th><th>Category</th><th>Priority</th><th>Status</th><th>Action</th></tr></thead><tbody>
      <tr v-for="(t,index) in tickets.data" :key="t.id" class="border-t"><td>{{ (tickets.current_page-1)*tickets.per_page+index+1 }}</td><td class="whitespace-nowrap">{{ formatDateTime(t.created_at) }}</td><td class="whitespace-nowrap font-semibold">{{ t.ticket_number }}</td><td class="min-w-48 max-w-xs break-words">{{ t.title }}</td><td>{{ t.category?.name }}</td><td><Badge :value="t.priority" /></td><td><Badge :value="t.status" /></td><td><div class="flex gap-3"><router-link class="font-semibold text-blue-700" :to="`/tickets/${t.id}`">View</router-link><button v-if="canCancel(t)" type="button" class="font-semibold text-rose-700" @click="openCancel(t)">Cancel Ticket</button></div></td></tr>
      <tr v-if="!tickets.data.length"><td colspan="8" class="text-center text-slate-500">No tickets found.</td></tr>
    </tbody></table></div><Pagination :page="tickets.current_page" :last="tickets.last_page" @change="page=$event;load()" />
  </template>
  <Modal v-if="modal" title="Create ticket" @close="close"><form class="space-y-4" novalidate @submit.prevent="create" @input="validation.interact($event);formError=''" @change="validation.interact($event);formError=''">
    <label><span class="label">Title</span><input v-model="form.title" name="title" class="input" required maxlength="255"><span v-if="validation.errors.title" class="text-sm text-red-700">{{ validation.errors.title }}</span></label>
    <label><span class="label">Category</span><select :value="form.category_id" name="category_id" class="input" required :disabled="categoriesLoading || !categories.length" @input="selectCategory" @change="selectCategory"><option value="">{{ categoriesLoading?'Loading categories…':'Select category' }}</option><option v-for="c in categories" :key="c.id" :value="String(c.id)">{{ c.name }}</option></select><span v-if="validation.errors.category_id" class="text-sm text-red-700">{{ validation.errors.category_id }}</span><span v-if="categoryError" role="alert" class="block text-sm text-red-700">{{ categoryError }} <button type="button" class="font-semibold underline" @click="loadCategories">Retry</button></span></label>
    <label><span class="label">Priority</span><select v-model="form.priority" name="priority" class="input" required><option v-for="p in ['low','medium','high','critical']" :key="p" :value="p">{{ p }}</option></select><span v-if="validation.errors.priority" class="text-sm text-red-700">{{ validation.errors.priority }}</span></label>
    <label><span class="label">Description</span><textarea v-model="form.description" name="description" class="input" rows="5" required></textarea><span v-if="validation.errors.description" class="text-sm text-red-700">{{ validation.errors.description }}</span></label>
    <p v-if="formError && !Object.values(validation.errors).some(Boolean)" role="alert" class="text-sm text-red-700">{{ formError }}</p><button class="btn-primary" :disabled="saving">{{ saving?'Creating…':'Create ticket' }}</button>
  </form></Modal>
  <Modal v-if="cancelTarget" title="Cancel ticket" @close="closeCancel"><form class="space-y-4" @submit.prevent="cancelTicket"><p class="text-sm text-slate-600">Cancel {{ cancelTarget.ticket_number }}?</p><label><span class="label">Cancellation Reason</span><textarea v-model="cancelReason" class="input" required minlength="3" maxlength="2000" rows="4" @input="cancelError='' "></textarea></label><p v-if="cancelError" role="alert" class="text-sm text-red-700">{{ cancelError }}</p><div class="flex justify-end gap-3"><button type="button" class="btn-secondary" :disabled="cancelling" @click="closeCancel">Keep ticket</button><button type="submit" class="btn-primary" :disabled="cancelling">{{ cancelling?'Cancelling…':'Cancel Ticket' }}</button></div></form></Modal>
</div></template>
