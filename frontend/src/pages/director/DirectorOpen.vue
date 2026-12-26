<template>
  <!-- Opened from the email an admin sends in Production Team Access. Signs
       this browser in and goes straight to the show; nothing to tap or type.
       See DirectorLinkLoginController. -->
  <q-page class="q-pa-md row justify-center">
    <div class="col-12 text-center" style="max-width: 460px">
      <div v-if="!problem" class="q-pa-xl">
        <q-spinner size="2.5em" color="secondary" />
        <div class="text-body1 q-mt-md">Signing you in…</div>
      </div>

      <q-card v-else flat bordered class="q-mt-lg">
        <q-card-section>
          <q-icon :name="matLinkOff" size="56px" color="grey-6" />
          <div class="text-h6 q-mt-sm">{{ problem.title }}</div>
          <div class="text-body2 text-grey-8 q-mt-md">{{ problem.message }}</div>
          <q-btn
            v-if="problem.retry"
            class="q-mt-lg"
            color="secondary"
            unelevated
            no-caps
            label="Try again"
            @click="signIn"
          />
          <q-btn
            v-else
            class="q-mt-lg"
            color="secondary"
            unelevated
            no-caps
            label="Email me a new link"
            :to="{ name: 'director-setup' }"
          />
        </q-card-section>
      </q-card>
    </div>
  </q-page>
</template>

<script setup>
import { matLinkOff } from "@quasar/extras/material-icons";
import { onMounted, ref } from "vue";
import { useRoute, useRouter } from "vue-router";
import { getToken, signInWithLink } from "src/director/api";

const route = useRoute();
const router = useRouter();

const problem = ref(null); // { title, message, retry? }

const signIn = async () => {
  problem.value = null;
  try {
    await signInWithLink(String(route.params.token || ""));
    router.replace({ name: "director-home" });
  } catch (e) {
    if (e.status === 422) {
      // An old link on a device that's still signed in: just open the page.
      if (getToken()) return router.replace({ name: "director-home" });
      problem.value = {
        title: "This link no longer works",
        message: "It may have expired. You can get a new one with your email address.",
      };
      return;
    }
    problem.value = {
      title: "Couldn't sign you in",
      message: e.status === 429 ? "Too many tries. Wait a minute and try again." : e.message,
      retry: true,
    };
  }
};

onMounted(signIn);
</script>
