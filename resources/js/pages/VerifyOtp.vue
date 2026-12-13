<script setup>
import { computed, onMounted, onUnmounted, ref } from "vue";
import { useRouter } from "vue-router";
import { api } from "../app";

const router = useRouter();
const input = ref(null);
const otpBoxes = ref(null);
const code = ref("");
const focused = ref(false);
const activeDigit = ref(0);
const email = ref("");
const error = ref("");
const notice = ref("");
const busy = ref(false);
const ready = ref(false);
const expiresAt = ref(0);
const resendAt = ref(0);
const currentTime = ref(Date.now());
const clockOffset = ref(0);
let timer;

const digits = computed(() =>
    Array.from({ length: 6 }, (_, index) => code.value[index] || ""),
);
const expiresIn = computed(() =>
    Math.max(0, Math.ceil((expiresAt.value - currentTime.value) / 1000)),
);
const resendIn = computed(() =>
    Math.max(0, Math.ceil((resendAt.value - currentTime.value) / 1000)),
);
const countdown = computed(
    () =>
        `${String(Math.floor(expiresIn.value / 60)).padStart(2, "0")}:${String(expiresIn.value % 60).padStart(2, "0")}`,
);

function syncActiveDigit() {
    activeDigit.value = Math.min(
        input.value?.selectionStart ?? code.value.length,
        5,
    );
}

function focusDigit(event) {
    const boxes = otpBoxes.value?.children;
    if (!boxes) return;
    const index = Array.from(boxes).findIndex(
        (box) => event.clientX < box.getBoundingClientRect().right,
    );
    const position = index < 0 ? 6 : index;
    input.value?.focus();
    input.value?.setSelectionRange(position, position);
    activeDigit.value = Math.min(position, 5);
}

function updateCode(event) {
    code.value = event.target.value.replace(/\D/g, "").slice(0, 6);
    event.target.value = code.value;
    syncActiveDigit();
    error.value = "";
}

function pasteCode(event) {
    event.preventDefault();
    if (busy.value) return;
    const pasted = event.clipboardData?.getData("text")?.trim();
    if (!/^\d{6}$/.test(pasted ?? "")) return;
    code.value = pasted;
    input.value.value = pasted;
    error.value = "";
    input.value?.focus();
    input.value?.setSelectionRange(pasted.length, pasted.length);
    syncActiveDigit();
    verify();
}

async function loadStatus() {
    try {
        const { data } = await api.get("/spa/password-reset/status");
        if (data.verified) return router.replace("/reset-password");
        email.value = data.email;
        clockOffset.value = Date.parse(data.server_now) - Date.now();
        expiresAt.value = Date.parse(data.expires_at);
        resendAt.value = Date.parse(data.resend_available_at);
        ready.value = true;
        currentTime.value = Date.now() + clockOffset.value;
        setTimeout(() => input.value?.focus(), 0);
    } catch {
        await router.replace("/forgot-password");
    }
}

async function verify() {
    if (busy.value || code.value.length !== 6) return;
    busy.value = true;
    error.value = "";
    try {
        await api.post("/spa/password-reset/verify", { code: code.value });
        await router.push("/reset-password");
    } catch (requestError) {
        error.value =
            requestError.response?.data?.message ||
            "Incorrect verification code.";
        input.value?.focus();
        input.value?.select();
        syncActiveDigit();
    } finally {
        busy.value = false;
    }
}

async function resend() {
    if (busy.value || resendIn.value > 0) return;
    busy.value = true;
    error.value = "";
    notice.value = "";
    try {
        const { data } = await api.post("/spa/forgot-password", {
            email: email.value,
        });
        clockOffset.value = Date.parse(data.server_now) - Date.now();
        expiresAt.value = Date.parse(data.expires_at);
        resendAt.value = Date.parse(data.resend_available_at);
        currentTime.value = Date.now() + clockOffset.value;
        code.value = "";
        if (input.value) input.value.value = "";
        activeDigit.value = 0;
        notice.value = "A new verification code has been sent.";
    } catch (requestError) {
        error.value =
            requestError.response?.data?.message ||
            "Unable to send the verification code. Please try again later.";
    } finally {
        busy.value = false;
    }
}

onMounted(() => {
    loadStatus();
    timer = setInterval(() => {
        currentTime.value = Date.now() + clockOffset.value;
    }, 1000);
});
onUnmounted(() => clearInterval(timer));
</script>
<template>
    <div
        class="flex min-h-screen items-center justify-center bg-slate-100 px-4 py-8"
    >
        <div class="card w-full max-w-md p-8">
            <div class="mb-6">
                <div class="text-3xl font-bold text-[#10243f]">AppCare</div>
                <h1 class="mt-3 text-xl font-semibold">Verify Your Email</h1>
                <p class="mt-1 text-sm text-slate-500">
                    Enter the 6-digit verification code sent to your email.
                </p>
            </div>
            <form v-if="ready" class="space-y-4" @submit.prevent="verify">
                <label class="label" for="verification-code"
                    >Verification Code</label
                >
                <div class="relative cursor-text" @click="focusDigit">
                    <input
                        id="verification-code"
                        ref="input"
                        :value="code"
                        class="pointer-events-none absolute inset-0 h-full w-full opacity-0"
                        type="text"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        pattern="[0-9]*"
                        maxlength="6"
                        aria-label="6-digit verification code"
                        @focus="
                            focused = true;
                            syncActiveDigit();
                        "
                        @blur="focused = false"
                        @click="syncActiveDigit"
                        @keyup="syncActiveDigit"
                        @select="syncActiveDigit"
                        @input="updateCode"
                        @paste="pasteCode"
                    />
                    <div
                        ref="otpBoxes"
                        aria-hidden="true"
                        class="flex gap-1.5 sm:gap-2"
                    >
                        <span
                            v-for="(digit, index) in digits"
                            :key="index"
                            class="flex h-12 min-w-0 flex-1 items-center justify-center rounded border bg-white text-xl font-semibold text-[#10243f]"
                            :class="
                                focused && activeDigit === index
                                    ? 'border-blue-600 ring-2 ring-blue-600'
                                    : 'border-slate-300'
                            "
                            >{{ digit }}</span
                        >
                    </div>
                </div>
                <p class="text-sm text-slate-500">
                    Code expires in {{ countdown }}
                </p>
                <p v-if="error" role="alert" class="text-sm text-red-700">
                    {{ error }}
                </p>
                <p v-if="notice" role="status" class="text-sm text-emerald-800">
                    {{ notice }}
                </p>
                <button
                    class="btn-primary w-full"
                    :disabled="busy || code.length !== 6"
                >
                    {{ busy ? "Verifying…" : "Verify Code" }}
                </button>
                <p class="text-center text-sm text-slate-600">
                    Didn't receive the code?
                    <span v-if="resendIn">Resend in {{ resendIn }}s</span
                    ><button
                        v-else
                        type="button"
                        class="font-semibold text-blue-700"
                        :disabled="busy"
                        @click="resend"
                    >
                        Resend Code
                    </button>
                </p>
            </form>
            <p class="mt-5 text-center text-sm text-slate-600">
                <router-link
                    to="/forgot-password"
                    class="font-semibold text-blue-700"
                    >Change email</router-link
                ><span class="mx-2">·</span
                ><router-link to="/login" class="font-semibold text-blue-700"
                    >Back to Sign In</router-link
                >
            </p>
        </div>
    </div>
</template>
