<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { api, auth, errorMessage } from '../app';
import { useFormValidation } from '../validation';
import Modal from '../components/Modal.vue';
import Pagination from '../components/Pagination.vue';
const articles=ref(null),page=ref(1),search=ref(''),selected=ref(null),modal=ref(false),error=ref(''),formError=ref(''),notice=ref(''),busy=ref(false);
const form=reactive({title:'',problem:'',solution:'',ticket_id:''}),staff=computed(()=>auth.user?.role!=='reporter'),visible=computed(()=>(articles.value?.data||[]));
const validation=useFormValidation();
let requestId=0;
async function load(){const current=++requestId;error.value='';try{const params={page:page.value};if(search.value.trim()) params.search=search.value;const result=(await api.get('/api/knowledge-articles',{params})).data.data;if(current===requestId) articles.value=result;}catch(e){if(current===requestId){articles.value=null;error.value=errorMessage(e);}}}
function open(){validation.reset();formError.value='';modal.value=true;}
function close(){modal.value=false;validation.reset();formError.value='';}
async function create(event){if(!validation.validate(event.target)) return;busy.value=true;formError.value='';
  try{await api.post('/api/knowledge-articles',{...form,ticket_id:form.ticket_id?Number(form.ticket_id):null});close();Object.assign(form,{title:'',problem:'',solution:'',ticket_id:''});notice.value='Article created.';page.value=1;await load();}
  catch(e){validation.server(e);formError.value=errorMessage(e);}finally{busy.value=false;}
}
onMounted(load);
</script>
<template><div><div class="mb-5 flex justify-between gap-3"><div><h1 class="page-title">Knowledge Base</h1><p class="text-sm text-slate-500">Reusable incident solutions</p></div><button v-if="staff" class="btn-primary" @click="open">New article</button></div>
  <p v-if="notice" role="status" class="mb-4 text-emerald-700">{{ notice }}</p><p v-if="error" role="alert" class="mb-4 text-red-700">{{ error }}</p>
  <label class="mb-5 block max-w-md"><span class="label">Search articles</span><input v-model="search" class="input" placeholder="Search title or content" @input="page=1;load()"></label>
  <div class="grid gap-4 md:grid-cols-2"><button v-for="article in visible" :key="article.id" class="card text-left hover:border-blue-400" @click="selected=article"><h2 class="font-semibold text-blue-800">{{ article.title }}</h2><p class="mt-2 line-clamp-2 text-sm text-slate-600">{{ article.problem }}</p><p v-if="article.ticket_id" class="mt-3 text-xs text-slate-500">Linked ticket #{{ article.ticket_id }}</p></button></div>
  <p v-if="articles && !visible.length" class="card text-sm text-slate-500">No articles found.</p><Pagination v-if="articles" :page="articles.current_page" :last="articles.last_page" @change="page=$event;load()" />
  <Modal v-if="selected" :title="selected.title" @close="selected=null"><div class="space-y-4 text-sm"><div><strong>Problem</strong><p class="mt-1 whitespace-pre-wrap">{{ selected.problem }}</p></div><div><strong>Solution</strong><p class="mt-1 whitespace-pre-wrap">{{ selected.solution }}</p></div><router-link v-if="selected.ticket_id" :to="`/tickets/${selected.ticket_id}`" class="text-blue-700" @click="selected=null">View linked ticket</router-link></div></Modal>
  <Modal v-if="modal" title="New knowledge article" @close="close"><form class="space-y-3" novalidate @submit.prevent="create" @input="validation.interact($event);formError=''">
    <label><span class="label">Title</span><input v-model="form.title" name="title" class="input" required maxlength="255"><span v-if="validation.errors.title" class="text-sm text-red-700">{{ validation.errors.title }}</span></label>
    <label><span class="label">Problem</span><textarea v-model="form.problem" name="problem" class="input" required></textarea><span v-if="validation.errors.problem" class="text-sm text-red-700">{{ validation.errors.problem }}</span></label>
    <label><span class="label">Solution</span><textarea v-model="form.solution" name="solution" class="input" required></textarea><span v-if="validation.errors.solution" class="text-sm text-red-700">{{ validation.errors.solution }}</span></label>
    <label><span class="label">Ticket ID (optional)</span><input v-model="form.ticket_id" name="ticket_id" class="input" type="number" min="1" step="1"><span v-if="validation.errors.ticket_id" class="text-sm text-red-700">{{ validation.errors.ticket_id }}</span></label>
    <p v-if="formError && !Object.values(validation.errors).some(Boolean)" role="alert" class="text-sm text-red-700">{{ formError }}</p><button class="btn-primary" :disabled="busy">Create article</button>
  </form></Modal>
</div></template>
