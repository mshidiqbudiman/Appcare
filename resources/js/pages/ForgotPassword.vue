<script setup>
import { reactive, ref } from "vue";
import { useRouter } from "vue-router";
import { api, errorMessage } from "../app";
import { useFormValidation } from "../validation";

const form = reactive({ email: "" });
const router = useRouter();
const busy = ref(false);
const error = ref("");
const validation = useFormValidation();
async function submit(event) {
    if (busy.value || !validation.validate(event.target)) return;

    busy.value = true;
    error.value = "";
    try {
        await api.post("/spa/forgot-password", form);
        await router.push("/verify-otp");
    } catch (requestError) {
        validation.server(requestError);
        error.value =
            requestError.response?.status === 503
                ? requestError.response.data.message
                : errorMessage(requestError);
    } finally {
        busy.value = false;
    }
}
</script>
<template>
    <div
        class="flex min-h-screen items-center justify-center bg-slate-100 px-4 py-8"
    >
        <div class="card w-full max-w-md p-8">
            <div class="mb-6">
                <div class="text-3xl font-bold text-[#10243f]">AppCare</div>
                <h1 class="mt-3 text-xl font-semibold">Forgot Password</h1>
                <p class="mt-1 text-sm text-slate-500">
                    Enter your email address and we'll send you a verification
                    code to reset your password.
                </p>
            </div>
            <form
                class="space-y-4"
                novalidate
                @submit.prevent="submit"
                @input="
                    validation.interact($event);
                    error = '';
                "
            >
                <div>
                    <label class="label" for="forgot-email">Email Address</label
                    ><input
                        id="forgot-email"
                        v-model="form.email"
                        name="email"
                        class="input"
                        type="email"
                        autocomplete="email"
                        required
                    />
                    <p
                        v-if="validation.errors.email"
                        class="text-sm text-red-700"
                    >
                        {{ validation.errors.email }}
                    </p>
                </div>
                <p
                    v-if="
                        error && !Object.values(validation.errors).some(Boolean)
                    "
                    role="alert"
                    class="text-sm text-red-700"
                >
                    {{ error }}
                </p>
                <button class="btn-primary w-full" :disabled="busy">
                    {{ busy ? "Sending…" : "Send Code" }}
                </button>
            </form>
            <p class="mt-5 text-center text-sm text-slate-600">
                <router-link to="/login" class="font-semibold text-blue-700"
                    >Back to Sign In</router-link
                >
            </p>
        </div>
    </div>
</template>
