<template>
  <!-- Opened from the sign-in email's "Sign me in" button, in whatever
       browser the email app uses. Approving here signs in the screen that
       asked (it's polling); if that's this same browser, it's signed in here
       too. See DirectorEmailLoginController. -->
  <q-page class="q-pa-md row justify-center">
    <div class="col-12 text-center" style="max-width: 460px">
      <div v-if="state === 'loading'" class="q-pa-xl">
        <q-spinner size="2.5em" color="secondary" />
      </div>

      <q-card v-else flat bordered class="q-mt-lg">
        <q-card-section v-if="state === 'ask'">
          <q-icon :name="matLogin" size="56px" color="secondary" />
          <div class="text-h6 q-mt-sm">Sign in to the director page?</div>
          <div class="text-body1 q-mt-md">
            On <b>{{ info.device_name }}</b>
          </div>
          <div class="text-caption text-grey-7">asked {{ askedAgo }}</div>
          <q-btn
            class="full-width q-mt-lg"
            color="secondary"
            unelevated
            no-caps
            size="lg"
            label="Yes, sign me in"
            :loading="approving"
            @click="approve"
          />
          <q-btn class="q-mt-sm" flat no-caps color="grey-8" label="That wasn't me" @click="state = 'declined'" />
        </q-card-section>

        <q-card-section v-else-if="state === 'done'">
          <q-icon :name="matCheckCircle" size="56px" color="positive" />
          <div class="text-h6 q-mt-sm">You're signed in</div>
          <div class="text-body1 q-mt-md">
            Go back to the director page on <b>{{ info.device_name }}</b> — it signs in by
            itself in a few seconds.
          </div>
          <div class="text-caption text-grey-7 q-mt-md">You can close this page.</div>
        </q-card-section>

        <q-card-section v-else-if="state === 'declined'">
          <q-icon :name="matBlock" size="56px" color="grey-6" />
          <div class="text-h6 q-mt-sm">Nobody was signed in</div>
          <div class="text-body2 text-grey-8 q-mt-md">
            The request will expire on its own. If you didn't ask to sign in, you can ignore
            the email.
          </div>
        </q-card-section>

        <q-card-section v-else>
          <q-icon :name="matLinkOff" size="56px" color="grey-6" />
          <div class="text-h6 q-mt-sm">{{ problemTitle }}</div>
          <div class="text-body2 text-grey-8 q-mt-md">{{ problemMessage }}</div>
          <q-btn
            class="q-mt-lg"
            color="secondary"
            unelevated
            no-caps
            label="Go to the director page"
            :to="{ name: 'director-setup' }"
          />
        </q-card-section>
      </q-card>
    </div>
  </q-page>
</template>

<script setup>
import { matBlock, matCheckCircle, matLinkOff, matLogin } from "@quasar/extras/material-icons";
import { formatDistanceToNow, parseISO } from "date-fns";
import { computed, onMounted, ref } from "vue";
import { useRoute, useRouter } from "vue-router";
import { approveLoginLink, claimEmailLogin, fetchLoginLink, getPendingLogin } from "src/director/api";

const route = useRoute();
const router = useRouter();
const token = String(route.params.token || "");

const state = ref("loading"); // loading | ask | done | declined | expired | used | invalid | error
const info = ref({});
const approving = ref(false);
const errorMessage = ref("");

const askedAgo = computed(() =>
  info.value.requested_at ? formatDistanceToNow(parseISO(info.value.requested_at), { addSuffix: true }) : "",
);

const problemTitle = computed(
  () =>
    ({
      expired: "This link has expired",
      used: "This link was already used",
      invalid: "This link isn't valid",
    })[state.value] || "Something went wrong",
);

const problemMessage = computed(() =>
  state.value === "used"
    ? "If the director page still isn't signed in, ask for a new link there."
    : state.value === "error"
      ? errorMessage.value
      : "Sign-in links work once, for 5 minutes. Ask for a new one on the director page.",
);

onMounted(async () => {
  try {
    info.value = await fetchLoginLink(token);
    state.value = info.value.valid ? "ask" : info.value.reason || "invalid";
  } catch (e) {
    errorMessage.value = e.message;
    state.value = "error";
  }
});

const approve = async () => {
  approving.value = true;
  try {
    const res = await approveLoginLink(token);
    if (res.status !== "success") {
      state.value = res.reason || "invalid";
      return;
    }
    // This same browser asked: sign it in right here.
    if (getPendingLogin()?.request_id === res.request_id && (await claimEmailLogin()) === "success") {
      router.replace({ name: "director-home" });
      return;
    }
    state.value = "done";
  } catch (e) {
    errorMessage.value = e.message;
    state.value = "error";
  } finally {
    approving.value = false;
  }
};
</script>
