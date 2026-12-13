<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { api, auth, loginErrorMessage } from "../app";
import { useFormValidation } from "../validation";
import PasswordInput from "../components/PasswordInput.vue";
const router = useRouter();
const route = useRoute();
const form = reactive({ email: "", password: "" });
const busy = ref(false);
const error = ref("");
const lockedUntil = ref(0);
const now = ref(Date.now());
const remaining = computed(() =>
    Math.max(0, Math.ceil((lockedUntil.value - now.value) / 1000)),
);
const lockMessage = computed(
    () =>
        `Too many sign-in attempts. Try again in ${String(Math.floor(remaining.value / 60)).padStart(2, "0")}:${String(remaining.value % 60).padStart(2, "0")}.`,
);
let clock;
let statusTimer;
let statusRequest = 0;

function setLock(data) {
    lockedUntil.value = data?.retry_after
        ? Date.now() + data.retry_after * 1000
        : 0;
    now.value = Date.now();
}

async function loadLock() {
    const request = ++statusRequest;
    try {
        const { data } = await api.get("/spa/login/status", {
            params: { email: form.email },
        });
        if (request === statusRequest) setLock(data);
    } catch {
        /* A failed status check must not block sign-in. */
    }
}

watch(
    () => form.email,
    () => {
        clearTimeout(statusTimer);
        statusTimer = setTimeout(loadLock, 250);
    },
);
onMounted(() => {
    clock = setInterval(() => {
        now.value = Date.now();
    }, 1000);
    loadLock();
});
onUnmounted(() => {
    clearInterval(clock);
    clearTimeout(statusTimer);
});
const resetSuccess = ref(route.query.reset === "1");
const validation = useFormValidation();
const showError = computed(
    () =>
        (remaining.value || error.value) &&
        !Object.values(validation.errors).some(Boolean),
);
async function submit(event) {
    resetSuccess.value = false;
    if (route.query.reset === "1") await router.replace("/login");
    if (busy.value || remaining.value || !validation.validate(event.target))
        return;

    busy.value = true;
    statusRequest++;
    error.value = "";
    try {
        auth.user = (await api.post("/spa/login", form)).data.data;
        validation.reset();
        await router.push("/");
    } catch (requestError) {
        validation.server(requestError);
        if (requestError.response?.status === 429)
            setLock(requestError.response.data);
        error.value = loginErrorMessage(requestError);
    } finally {
        busy.value = false;
    }
}
</script>
<template>
    <div
        class="flex min-h-screen items-center justify-center bg-slate-100 px-4"
    >
        <div class="card w-full max-w-md p-8">
            <div class="mb-8">
                <div class="text-3xl font-bold text-[#10243f]">AppCare</div>
                <p class="mt-2 text-sm text-slate-500">
                    Sign in to manage incidents and support work.
                </p>
            </div>
            <p
                v-if="route.query.registered === '1'"
                role="status"
                class="mb-5 rounded bg-emerald-50 p-3 text-sm text-emerald-800"
            >
                Account created. Please sign in.
            </p>
            <p
                v-if="resetSuccess"
                role="status"
                class="mb-5 rounded bg-emerald-50 p-3 text-sm text-emerald-800"
            >
                Your password has been reset successfully. Please sign in.
            </p>
            <form
                class="space-y-5"
                novalidate
                @submit.prevent="submit"
                @input="
                    validation.interact($event);
                    error = '';
                "
            >
                <div>
                    <label class="label" for="email">Email</label
                    ><input
                        id="email"
                        v-model="form.email"
                        name="email"
                        class="input"
                        type="email"
                        autocomplete="username"
                        required
                    />
                    <p
                        v-if="validation.errors.email"
                        class="text-sm text-red-700"
                    >
                        {{ validation.errors.email }}
                    </p>
                </div>
                <div>
                    <label class="label" for="password">Password</label
                    ><PasswordInput
                        id="password"
                        v-model="form.password"
                        name="password"
                        autocomplete="current-password"
                        required
                    />
                    <p
                        v-if="validation.errors.password"
                        class="text-sm text-red-700"
                    >
                        {{ validation.errors.password }}
                    </p>
                    <div
                        class="mt-2 flex min-h-5 flex-wrap items-center justify-between gap-x-2 text-sm"
                    >
                        <p
                            class="min-w-0 flex-1 break-words text-red-700"
                            :class="{ invisible: !showError }"
                            :role="showError ? 'alert' : undefined"
                        >
                            {{
                                showError
                                    ? remaining
                                        ? lockMessage
                                        : error
                                    : "\u00a0"
                            }}
                        </p>
                        <router-link
                            to="/forgot-password"
                            class="shrink-0 font-semibold text-blue-700"
                            >Forgot password?</router-link
                        >
                    </div>
                </div>
                <button
                    class="btn-primary w-full"
                    :disabled="busy || remaining"
                >
                    {{ busy ? "Signing in…" : "Sign in" }}
                </button>
            </form>
            <p class="mt-5 text-center text-sm text-slate-600">
                New to AppCare?
                <router-link to="/register" class="font-semibold text-blue-700"
                    >Sign Up</router-link
                >
            </p>
        </div>
    </div>
</template>
