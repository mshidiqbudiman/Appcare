<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { api, auth, errorMessage } from '../app';
import { useFormValidation } from '../validation';
import Badge from '../components/Badge.vue';
const route=useRoute(),ticket=ref(null),logs=ref([]),loading=ref(true),error=ref(''),notice=ref(''),busy=ref(false),agents=ref([]);
const note=ref(''),assignee=ref(''),verification=ref(''),resolution=reactive({root_cause:'',solution:''});
const assignmentValidation=useFormValidation(),noteValidation=useFormValidation(),resolutionValidation=useFormValidation(),statusValidation=useFormValidation();
const staff=computed(()=>['admin','support'].includes(auth.user?.role)),next=computed(()=>({open:'in_progress',in_progress:'resolved',resolved:'closed'})[ticket.value?.status]);
async function load(){loading.value=true;try{ticket.value=(await api.get(`/api/tickets/${route.params.id}`)).data.data;logs.value=(await api.get(`/api/tickets/${route.params.id}/logs`)).data.data.data;assignee.value=ticket.value.assigned_to||'';}catch(e){error.value=errorMessage(e);}finally{loading.value=false;}}
async function action(fn,success,validation=null,after=null){busy.value=true;error.value='';notice.value='';try{await fn();notice.value=success;validation?.reset();after?.();await load();}catch(e){validation?.server(e);error.value=errorMessage(e);}finally{busy.value=false;}}
function submit(event,validation,fn,success,after=null){if(!validation.validate(event.target))return;action(fn,success,validation,after);}
function move(){if(next.value==='closed' && !verification.value.trim()){statusValidation.errors.verification_notes='Verification notes are required.';return;}action(()=>api.patch(`/api/tickets/${ticket.value.id}/status`,{status:next.value,verification_notes:verification.value}),'Status updated.',statusValidation,()=>{verification.value='';});}
watch(next,()=>statusValidation.reset());
onMounted(async()=>{if(staff.value){try{agents.value=(await api.get('/api/support-agents')).data.data;}catch(e){error.value=errorMessage(e);}}await load();});
</script>
<template><div><router-link to="/tickets" class="text-sm text-blue-700">← Back to tickets</router-link>
  <p v-if="loading" class="card mt-5">Loading ticket…</p><p v-else-if="error && !ticket" role="alert" class="card mt-5 text-red-700">{{ error }}</p>
  <template v-else-if="ticket"><div class="mb-5 mt-4 flex flex-wrap items-start justify-between gap-3"><div><h1 class="page-title">{{ ticket.ticket_number }}</h1><p class="text-slate-600">{{ ticket.title }}</p></div><div class="flex gap-2"><Badge :value="ticket.priority" /><Badge :value="ticket.status" /></div></div>
    <p v-if="notice" role="status" class="mb-4 rounded bg-emerald-50 p-3 text-sm text-emerald-800">{{ notice }}</p><p v-if="error && ![assignmentValidation,noteValidation,resolutionValidation,statusValidation].some(v=>Object.values(v.errors).some(Boolean))" role="alert" class="mb-4 rounded bg-red-50 p-3 text-sm text-red-700">{{ error }}</p>
    <div class="grid gap-5 lg:grid-cols-3"><div class="space-y-5 lg:col-span-2">
      <section class="card"><h2 class="mb-4 text-lg font-semibold">Incident details</h2><div class="grid gap-4 text-sm sm:grid-cols-2"><div><div class="text-slate-500">Category</div>{{ ticket.category?.name }}</div><div><div class="text-slate-500">Reporter</div>{{ ticket.reporter?.name }}</div><div><div class="text-slate-500">Assigned support</div>{{ ticket.assignee?.name || 'Unassigned' }}</div><div><div class="text-slate-500">Created</div>{{ new Date(ticket.created_at).toLocaleString() }}</div></div><div class="mt-5 border-t pt-4 whitespace-pre-wrap text-sm">{{ ticket.description }}</div></section>
      <section class="card"><h2 class="mb-4 text-lg font-semibold">Resolution</h2><template v-if="ticket.resolution"><div class="space-y-3 text-sm"><div><strong>Root cause</strong><p class="mt-1 whitespace-pre-wrap">{{ ticket.resolution.root_cause }}</p></div><div><strong>Solution</strong><p class="mt-1 whitespace-pre-wrap">{{ ticket.resolution.solution }}</p></div><div v-if="ticket.resolution.verification_notes"><strong>Verification</strong><p class="mt-1 whitespace-pre-wrap">{{ ticket.resolution.verification_notes }}</p></div></div></template><p v-else-if="!staff || ticket.status!=='in_progress'" class="text-sm text-slate-500">No resolution recorded.</p>
        <form v-else class="space-y-3" novalidate @submit.prevent="submit($event,resolutionValidation,()=>api.post(`/api/tickets/${ticket.id}/resolution`,resolution),'Resolution recorded.')" @input="resolutionValidation.interact($event);error=''">
          <label><span class="label">Root cause</span><textarea v-model="resolution.root_cause" name="root_cause" class="input" required rows="3"></textarea><span v-if="resolutionValidation.errors.root_cause" class="text-sm text-red-700">{{ resolutionValidation.errors.root_cause }}</span></label>
          <label><span class="label">Solution</span><textarea v-model="resolution.solution" name="solution" class="input" required rows="3"></textarea><span v-if="resolutionValidation.errors.solution" class="text-sm text-red-700">{{ resolutionValidation.errors.solution }}</span></label><button class="btn-primary" :disabled="busy">Record resolution</button>
        </form>
      </section>
      <section class="card"><h2 class="mb-4 text-lg font-semibold">Activity timeline</h2><p v-if="!logs.length" class="text-sm text-slate-500">No activity yet.</p><ol class="space-y-4"><li v-for="log in logs" :key="log.id" class="border-l-2 border-blue-200 pl-4 text-sm"><div class="font-semibold capitalize">{{ log.action.replaceAll('_',' ') }}</div><div class="text-slate-500">{{ log.user?.name }} · {{ new Date(log.created_at).toLocaleString() }}</div><p class="mt-1 whitespace-pre-wrap">{{ log.notes }}</p></li></ol></section>
    </div><div v-if="staff" class="space-y-5">
      <section class="card"><h2 class="mb-3 font-semibold">Assignment</h2><form class="space-y-3" novalidate @submit.prevent="submit($event,assignmentValidation,()=>api.patch(`/api/tickets/${ticket.id}/assign`,{assigned_to:Number(assignee)}),'Assignment updated.')" @change="assignmentValidation.interact($event);error=''">
        <label><span class="label">Support agent</span><select v-model="assignee" name="assigned_to" class="input" required><option value="">Select agent</option><option v-for="agent in agents" :key="agent.id" :value="agent.id">{{ agent.name }} ({{ agent.role }})</option></select><span v-if="assignmentValidation.errors.assigned_to" class="text-sm text-red-700">{{ assignmentValidation.errors.assigned_to }}</span></label><button class="btn-primary" :disabled="busy || ticket.status==='closed'">Assign</button>
      </form></section>
      <section v-if="next" class="card"><h2 class="mb-3 font-semibold">Status transition</h2><p class="mb-3 text-sm">Next status: <Badge :value="next" /></p><label v-if="next==='closed'"><span class="label">Verification notes</span><textarea v-model="verification" name="verification_notes" class="input" required rows="3" @input="statusValidation.interact($event);error=''"></textarea><span v-if="statusValidation.errors.verification_notes" class="text-sm text-red-700">{{ statusValidation.errors.verification_notes }}</span></label><button class="btn-primary mt-3" :disabled="busy || (next==='resolved' && !ticket.resolution)" @click="move">Move to {{ next.replace('_',' ') }}</button></section>
      <section class="card"><h2 class="mb-3 font-semibold">Investigation note</h2><form class="space-y-3" novalidate @submit.prevent="submit($event,noteValidation,()=>api.post(`/api/tickets/${ticket.id}/logs`,{notes:note}),'Note added.',()=>{note='';})" @input="noteValidation.interact($event);error=''">
        <label><span class="label">Notes</span><textarea v-model="note" name="notes" class="input" required rows="4"></textarea><span v-if="noteValidation.errors.notes" class="text-sm text-red-700">{{ noteValidation.errors.notes }}</span></label><button class="btn-primary" :disabled="busy">Add note</button>
      </form></section>
    </div></div>
  </template>
</div></template>
