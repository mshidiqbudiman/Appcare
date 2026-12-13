<script setup>
defineProps({ page: Number, last: Number });
defineEmits(["change"]);
</script>
<template>
    <div v-if="last > 1" class="flex items-center justify-end gap-3 py-4">
        <button
            class="btn-secondary"
            :disabled="page <= 1"
            @click="$emit('change', page - 1)"
        >
            Previous</button
        ><span class="text-sm text-slate-600"
            >Page {{ page }} of {{ last }}</span
        ><button
            class="btn-secondary"
            :disabled="page >= last"
            @click="$emit('change', page + 1)"
        >
            Next
        </button>
    </div>
</template>
