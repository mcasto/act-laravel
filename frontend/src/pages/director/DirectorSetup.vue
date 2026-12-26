<template>
  <q-page class="q-pa-md row justify-center">
    <div class="col-12" style="max-width: 460px">
      <div class="text-h5 q-mt-md q-mb-xs">Welcome</div>
      <div class="text-body2 text-grey-8 q-mb-lg">
        Use the link the theater emailed you, or enter your email and we'll send you a new one.
      </div>

      <!-- Waiting for the emailed link to be tapped -->
      <q-card v-if="pending" flat bordered>
        <q-card-section class="text-center">
          <q-icon :name="matMarkEmailUnread" size="56px" color="secondary" />
          <div class="text-h6 q-mt-sm">Check your email</div>
          <div class="text-body2 q-mt-xs">
            We sent a sign-in link to <b>{{ pending.email }}</b>.
          </div>
          <div class="text-body2 text-grey-8 q-mt-md">
            Tap <b>Sign me in</b> in that email. This screen signs you in by itself — you
            don't need to type anything.
          </div>
          <div class="row items-center justify-center q-mt-lg q-gutter-sm text-grey-7">
            <q-spinner-dots color="secondary" size="2em" />
            <span v-if="secondsLeft > 0">Waiting… link valid for {{ countdown }}</span>
          </div>
          <div v-if="secondsLeft <= 0" class="text-negative q-mt-sm">
            The link has expired. Send a new one.
          </div>
        </q-card-section>
        <q-card-section class="text-caption text-grey-7 q-pt-none text-center">
          No email after a minute? Check your spam folder, and make sure this is the email
          address the theater has for you.
        </q-card-section>
        <q-card-actions align="center">
          <q-btn flat no-caps color="secondary" label="Send a new link" :loading="sending" @click="send(pending.email)" />
          <q-btn flat no-caps color="grey-8" label="Use a different email" @click="cancelPending" />
        </q-card-actions>
      </q-card>

      <!-- Email form -->
      <q-card v-else flat bordered>
        <q-card-section>
          <q-form @submit="send(email)">
            <q-input
              v-model="email"
              type="email"
              label="Your email"
              hint="The email address the theater has for you"
              outlined
              autofocus
              autocomplete="email"
              inputmode="email"
              :rules="[(v) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test((v || '').trim()) || 'Enter your email address']"
              lazy-rules
            />
            <q-banner v-if="error" dense rounded class="q-mt-md bg-red-1 text-negative">{{ error }}</q-banner>
            <q-btn
              type="submit"
              color="secondary"
              label="Email me a sign-in link"
              no-caps
              unelevated
              class="full-width q-mt-lg"
              size="lg"
              :loading="sending"
            />
          </q-form>
        </q-card-section>
      </q-card>

      <q-card v-if="installPrompt" flat bordered class="q-mt-md">
        <q-card-section class="row items-center no-wrap">
          <div class="col text-body2">
            Install ACT Director to open it like an app, without the browser bars.
          </div>
          <q-btn color="primary" no-caps unelevated label="Install" @click="install" />
        </q-card-section>
      </q-card>
    </div>
  </q-page>
</template>

<script setup>
import { matMarkEmailUnread } from "@quasar/extras/material-icons";
import { computed, inject, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { useRouter } from "vue-router";
import {
  claimEmailLogin,
  clearPendingLogin,
  getPendingLogin,
  getToken,
  requestEmailLogin,
} from "src/director/api";

const router = useRouter();
const installPrompt = inject("directorInstallPrompt");
const install = inject("directorInstall");

const signedIn = () => router.replace({ name: "director-home" });

// ---- Email sign-in ----

const email = ref(getPendingLogin()?.email || "");
const pending = ref(getPendingLogin());
const sending = ref(false);
const error = ref("");

const send = async (address) => {
  sending.value = true;
  error.value = "";
  try {
    pending.value = await requestEmailLogin(address);
    email.value = address;
  } catch (e) {
    error.value = e.status === 429 ? "Too many tries. Wait a minute and try again." : e.message;
    pending.value = null;
  } finally {
    sending.value = false;
  }
};

const cancelPending = () => {
  clearPendingLogin();
  pending.value = null;
};

// Countdown for the link's 5 minutes.
const now = ref(Date.now());
const secondsLeft = computed(() =>
  pending.value ? Math.round((new Date(pending.value.expires_at).getTime() - now.value) / 1000) : 0,
);
const countdown = computed(() => {
  const s = Math.max(0, secondsLeft.value);
  return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, "0")}`;
});

// Poll every 3 seconds while waiting, and straight away when the page comes
// back to the front (e.g. switching back from the email app).
let pollTimer = null;
let clockTimer = null;
let polling = false;
const poll = async () => {
  if (!pending.value || polling) return;
  polling = true;
  try {
    const status = await claimEmailLogin();
    if (status === "success") return signedIn();
    // Past its 5 minutes and never approved: stop asking ("Send a new link" restarts).
    if (status === "expired" && secondsLeft.value <= 0) clearInterval(pollTimer);
  } catch {
    // offline or a dropped request — keep waiting
  } finally {
    polling = false;
  }
};
const onVisible = () => document.visibilityState === "visible" && poll();

watch(
  pending,
  (value) => {
    clearInterval(pollTimer);
    if (value) pollTimer = setInterval(poll, 3000);
  },
  { immediate: true },
);

onMounted(() => {
  if (getToken()) return signedIn();
  clockTimer = setInterval(() => (now.value = Date.now()), 1000);
  document.addEventListener("visibilitychange", onVisible);
  window.addEventListener("focus", poll);
});

onBeforeUnmount(() => {
  clearInterval(pollTimer);
  clearInterval(clockTimer);
  document.removeEventListener("visibilitychange", onVisible);
  window.removeEventListener("focus", poll);
});
</script>
