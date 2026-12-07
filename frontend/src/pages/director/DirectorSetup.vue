<template>
  <q-page class="q-pa-md row justify-center">
    <div class="col-12" style="max-width: 460px">
      <div class="text-h5 q-mt-md q-mb-xs">Welcome</div>
      <div class="text-body2 text-grey-8 q-mb-lg">
        Ticket sales, auditions and registrations for the show you're working on.
      </div>

      <!-- iPhone/iPad: an app added to the home screen has its own storage,
           so signing in here in Safari doesn't carry over to it. Install first. -->
      <q-card v-if="showIosInstallFirst" flat bordered class="q-mb-md">
        <q-card-section>
          <div class="text-subtitle1 text-weight-medium q-mb-sm">
            Add it to your Home Screen first
          </div>
          <ol class="q-pl-md q-my-none text-body2">
            <li>Tap the <b>Share</b> button in Safari's toolbar.</li>
            <li>Choose <b>Add to Home Screen</b>, then <b>Add</b>.</li>
            <li>Open <b>ACT Director</b> from your Home Screen and sign in there.</li>
          </ol>
          <div class="text-caption text-grey-7 q-mt-sm">
            Signing in here in Safari doesn't carry over to the Home Screen app.
          </div>
        </q-card-section>
        <q-card-actions>
          <q-btn
            flat
            no-caps
            color="secondary"
            label="I'll just use it in Safari"
            @click="iosUseBrowser = true"
          />
        </q-card-actions>
      </q-card>

      <template v-else>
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
            <q-form @submit="send(email)" class="q-gutter-md">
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
              <q-banner v-if="error" dense rounded class="bg-red-1 text-negative">{{ error }}</q-banner>
              <q-btn
                type="submit"
                color="secondary"
                label="Email me a sign-in link"
                no-caps
                unelevated
                class="full-width"
                size="lg"
                :loading="sending"
              />
              <div class="text-caption text-grey-7">
                Signing in on: <b>{{ deviceName }}</b>
                <q-btn flat dense no-caps size="sm" color="secondary" label="change" @click="editDevice = !editDevice" />
              </div>
              <q-input
                v-if="editDevice"
                v-model="deviceName"
                label="Name for this device"
                hint="Helps the theater tell your devices apart"
                outlined
                dense
                maxlength="100"
              />
            </q-form>
          </q-card-section>
        </q-card>

        <!-- Admin setup codes still work -->
        <q-card flat bordered class="q-mt-md">
          <q-expansion-item
            v-model="codeOpen"
            label="Have a setup code from the theater?"
            header-class="text-body2 text-grey-8"
            dense
          >
            <q-separator />
            <q-card-section>
              <q-form @submit="submitCode" class="q-gutter-md">
                <q-input
                  v-model="code"
                  label="Setup code"
                  outlined
                  maxlength="8"
                  autocapitalize="characters"
                  autocomplete="one-time-code"
                  input-class="text-h6 text-weight-bold"
                  input-style="letter-spacing: 0.2em; text-transform: uppercase; font-family: monospace;"
                  :rules="[(v) => (v || '').trim().length === 8 || 'Codes are 8 characters']"
                  lazy-rules
                />
                <q-banner v-if="codeError" dense rounded class="bg-red-1 text-negative">{{ codeError }}</q-banner>
                <q-btn type="submit" color="secondary" outline no-caps label="Connect" class="full-width" :loading="submittingCode" />
              </q-form>
            </q-card-section>
          </q-expansion-item>
        </q-card>
      </template>

      <q-card v-if="installPrompt" flat bordered class="q-mt-md">
        <q-card-section class="row items-center no-wrap">
          <div class="col text-body2">
            Install ACT Director to open it like an app, without the browser bars.
          </div>
          <q-btn color="primary" no-caps unelevated label="Install" @click="install" />
        </q-card-section>
      </q-card>

      <!-- Only on this Setup screen, i.e. only while this device isn't
           signed in yet. Covers both sides, since a new director is often
           setting this up together with an admin. -->
      <q-card flat bordered class="q-mt-lg">
        <q-expansion-item
          v-model="howToOpen"
          :icon="matHelpOutline"
          label="How signing in works"
          caption="New here? Start here."
          header-class="text-weight-medium"
        >
          <q-separator />
          <q-card-section class="text-body2">
            <div class="text-subtitle2 q-mb-xs">1. The theater's admin gives you access</div>
            <div class="text-grey-8 q-mb-sm">
              Someone on the admin team with full access to Shows and Users does this
              once per person, on the website's admin pages:
            </div>
            <ol class="q-pl-md q-mt-none q-mb-md">
              <li>
                <b>Users:</b> if you don't have an account yet, they add you with the
                <b>+</b> button, with your email address. You don't need any admin
                permissions, and the account doesn't give you access to the rest of the admin.
              </li>
              <li>
                <b>Shows &rarr; edit your show &rarr; the gear (&#9881;) menu &rarr;
                Production Team Access:</b> they click <b>Add person</b>, pick you, set
                your role (Director, Assistant Director, Miscellaneous) and check the
                start and end dates, then save. You'll see the show only between those
                dates.
              </li>
            </ol>

            <div class="text-subtitle2 q-mb-xs">2. You sign in</div>
            <ol class="q-pl-md q-mt-none q-mb-md">
              <li v-if="isIosDevice">
                On an iPhone or iPad, first add this page to your Home Screen (Share
                &rarr; <b>Add to Home Screen</b>) and open it from there.
              </li>
              <li v-else>
                Optional: install it like an app with the <b>Install</b> button (or your
                browser's install / "Add to Home screen" option).
              </li>
              <li>
                Open <b>{{ directorUrl }}</b>, enter your email and tap <b>Email me a
                sign-in link</b>.
              </li>
              <li>
                In the email, tap <b>Sign me in</b> — on any device, even a different one.
                The page that asked signs itself in. The link works once, for 5 minutes.
              </li>
              <li>That's it: this device stays signed in.</li>
            </ol>

            <div class="text-caption text-grey-7">
              No email? It only goes to someone on a show's production team whose access
              hasn't ended, at the address on their account. If you see "No active shows"
              after signing in, your access dates haven't started yet or have ended — the
              admin can change them under Production Team Access. Lost a device? The admin
              can disconnect it under Users &rarr; the devices icon &rarr; Revoke.
            </div>
          </q-card-section>
        </q-expansion-item>
      </q-card>
    </div>
  </q-page>
</template>

<script setup>
import { matHelpOutline, matMarkEmailUnread } from "@quasar/extras/material-icons";
import { computed, inject, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { useRouter } from "vue-router";
import {
  claimEmailLogin,
  clearPendingLogin,
  getPendingLogin,
  getToken,
  guessDeviceName,
  isIos,
  isStandalone,
  pair,
  requestEmailLogin,
} from "src/director/api";

const router = useRouter();
const installPrompt = inject("directorInstallPrompt");
const install = inject("directorInstall");

const deviceName = ref(guessDeviceName() + (isStandalone() ? " (app)" : ""));
const editDevice = ref(false);
const iosUseBrowser = ref(false);
const showIosInstallFirst = computed(() => isIos() && !isStandalone() && !iosUseBrowser.value);

const isIosDevice = isIos();
const directorUrl = `${window.location.host}/director`;

// Open by default on a first visit in a browser; the installed app gets the
// form without the wall of text (it can still be expanded).
const howToOpen = ref(!isStandalone());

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
    pending.value = await requestEmailLogin(address, deviceName.value || guessDeviceName());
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

// ---- Admin setup code (still works) ----

const codeOpen = ref(false);
const code = ref("");
const submittingCode = ref(false);
const codeError = ref("");

const submitCode = async () => {
  submittingCode.value = true;
  codeError.value = "";
  try {
    await pair(code.value.toUpperCase(), deviceName.value || guessDeviceName());
    clearPendingLogin();
    signedIn();
  } catch (e) {
    codeError.value =
      e.status === 429
        ? "Too many attempts. Wait a minute and try again."
        : e.status === 422 && e.body?.errors
          ? "Check the code."
          : e.message;
  } finally {
    submittingCode.value = false;
  }
};
</script>
