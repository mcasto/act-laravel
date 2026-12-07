<template>
  <div class="audition-signup q-px-md q-pb-xl">
    <q-banner v-if="!open" dense rounded class="bg-warning text-black q-mb-lg">
      Preview: the forms below work only on the live audition page.
    </q-banner>

    <!-- Scripts & sides: public, so people can look over the parts before registering -->
    <q-card v-if="files.length" flat bordered class="q-mb-lg">
      <q-card-section>
        <div class="text-h6">Scripts &amp; sides</div>
        <div class="text-caption text-grey-8">Look over the parts and audition material.</div>
      </q-card-section>
      <q-list separator>
        <q-item v-for="f in files" :key="f.url" clickable tag="a" :href="f.url" target="_blank" rel="noopener">
          <q-item-section avatar>
            <q-icon :name="matDescription" color="primary" />
          </q-item-section>
          <q-item-section>
            <q-item-label>{{ f.name }}</q-item-label>
            <q-item-label caption>{{ fileSize(f.size) }}</q-item-label>
          </q-item-section>
          <q-item-section side>
            <q-icon :name="matDownload" />
          </q-item-section>
        </q-item>
      </q-list>
    </q-card>

    <!-- Register (the page's "Register to Audition" button jumps here) -->
    <q-card id="register" flat bordered class="q-mb-lg">
      <q-card-section>
        <div class="text-h6">Register to audition</div>
      </q-card-section>

      <q-card-section v-if="registered && !editing" class="q-pt-none">
        <div class="row items-center no-wrap q-gutter-sm">
          <q-icon :name="matCheckCircle" color="positive" size="md" />
          <div class="text-body1">
            <template v-if="justRegistered">
              Thanks, {{ registered.first_name }} — you're registered! A confirmation is on its
              way to <b>{{ registered.email }}</b>.
            </template>
            <template v-else>
              You're registered as <b>{{ registered.first_name }} {{ registered.last_name }}</b>
              ({{ registered.email }}).
            </template>
          </div>
        </div>
        <div class="q-mt-sm">
          <q-btn flat dense no-caps color="primary" label="Change my details or register someone else" @click="startEditing" />
        </div>
      </q-card-section>

      <q-card-section v-else class="q-pt-none">
        <q-form ref="registerForm" greedy class="row q-col-gutter-md" @submit.prevent="register">
          <div class="col-12 col-sm-6">
            <q-input v-model="reg.first_name" label="First name *" outlined autocomplete="given-name" :rules="[required]" :disable="!open" lazy-rules />
          </div>
          <div class="col-12 col-sm-6">
            <q-input v-model="reg.last_name" label="Last name *" outlined autocomplete="family-name" :rules="[required]" :disable="!open" lazy-rules />
          </div>
          <div class="col-12 col-sm-6">
            <q-input v-model="reg.email" label="Email *" type="email" outlined autocomplete="email" :rules="[required, email]" :disable="!open" lazy-rules />
          </div>
          <div class="col-12 col-sm-6">
            <q-input v-model="reg.phone" label="WhatsApp / phone *" type="tel" outlined autocomplete="tel" :rules="[required]" :disable="!open" lazy-rules />
          </div>
          <!-- Honeypot: hidden from people, filled in by bots -->
          <input v-model="reg.website" class="hp" type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" />
          <div class="col-12 row items-center q-gutter-sm">
            <q-btn type="submit" color="primary" unelevated no-caps size="lg" label="Register" :loading="registering" :disable="!open" />
            <q-btn v-if="registered" flat no-caps label="Cancel" @click="editing = false" />
          </div>
        </q-form>
      </q-card-section>
    </q-card>

    <!-- Contact the director -->
    <q-card id="contact-director" flat bordered>
      <q-card-section>
        <div class="text-h6">Contact the director</div>
        <div class="text-caption text-grey-8">Questions about the auditions or the roles? Send the director a message.</div>
      </q-card-section>

      <q-card-section v-if="messageSent" class="q-pt-none">
        <div class="row items-center no-wrap q-gutter-sm">
          <q-icon :name="matCheckCircle" color="positive" size="md" />
          <div class="text-body1">Your message was sent. The director will reply to {{ contact.email }}.</div>
        </div>
        <q-btn flat dense no-caps color="primary" class="q-mt-sm" label="Send another message" @click="newMessage" />
      </q-card-section>

      <q-card-section v-else class="q-pt-none">
        <q-form ref="contactForm" greedy class="row q-col-gutter-md" @submit.prevent="sendMessage">
          <div class="col-12 col-sm-6">
            <q-input v-model="contact.name" label="Your name *" outlined autocomplete="name" :rules="[required]" :disable="!open" lazy-rules />
          </div>
          <div class="col-12 col-sm-6">
            <q-input v-model="contact.email" label="Your email *" type="email" outlined autocomplete="email" :rules="[required, email]" :disable="!open" lazy-rules />
          </div>
          <div class="col-12">
            <q-input v-model="contact.subject" label="Subject *" outlined maxlength="200" :rules="[required]" :disable="!open" lazy-rules />
          </div>
          <div class="col-12">
            <q-input v-model="contact.message" label="Message *" type="textarea" outlined autogrow maxlength="5000" input-style="min-height: 7em" :rules="[required]" :disable="!open" lazy-rules />
          </div>
          <input v-model="contact.website" class="hp" type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" />
          <div class="col-12">
            <q-btn type="submit" color="primary" unelevated no-caps label="Send message" :loading="sending" :disable="!open" />
          </div>
        </q-form>
      </q-card-section>
    </q-card>
  </div>
</template>

<script setup>
import { matCheckCircle, matDescription, matDownload } from "@quasar/extras/material-icons";
import { Notify } from "quasar";
import callApi from "src/assets/call-api";
import { fileSize } from "src/assets/audition-manage-api";
import { computed, nextTick, reactive, ref, watch } from "vue";

const props = defineProps({
  // The public audition (from /current-audition or the preview endpoint)
  audition: { type: Object, required: true },
});

const open = computed(() => !!props.audition.registration_open);
const files = computed(() => props.audition.files || []);

const required = (v) => !!String(v ?? "").trim() || "Required";
const email = (v) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(v ?? "").trim()) || "Enter a valid email";

// What this browser registered with, per audition — shows "You're
// registered" on a return visit and fills in the contact form.
const storageKey = computed(() => `act-audition-registration:${props.audition.id}`);
const readSaved = () => {
  try {
    return JSON.parse(localStorage.getItem(storageKey.value) || "null");
  } catch {
    return null;
  }
};

const registered = ref(null);
const justRegistered = ref(false);
const editing = ref(false);
const registering = ref(false);
const registerForm = ref(null);
const reg = reactive({ first_name: "", last_name: "", email: "", phone: "", website: "" });

const contact = reactive({ name: "", email: "", subject: "", message: "", website: "" });
const contactForm = ref(null);
const sending = ref(false);
const messageSent = ref(false);

const fillContactFrom = (r) => {
  if (!r) return;
  if (!contact.name.trim()) contact.name = `${r.first_name} ${r.last_name}`.trim();
  if (!contact.email.trim()) contact.email = r.email;
};

watch(
  storageKey,
  () => {
    registered.value = readSaved();
    justRegistered.value = false;
    editing.value = false;
    fillContactFrom(registered.value);
  },
  { immediate: true },
);

const startEditing = () => {
  Object.assign(reg, { first_name: "", last_name: "", email: "", phone: "", website: "" });
  editing.value = true;
};

const register = async () => {
  if (!open.value) return;
  registering.value = true;
  try {
    const res = await callApi({
      path: `/auditions/${props.audition.id}/register`,
      method: "post",
      payload: { ...reg },
    });
    if (!res) return; // error already shown

    registered.value = res.registration;
    justRegistered.value = true;
    editing.value = false;
    try {
      localStorage.setItem(storageKey.value, JSON.stringify(res.registration));
    } catch {
      // storage blocked — fine, it's only a convenience
    }
    // A new registration's details replace whatever the contact form had.
    contact.name = `${res.registration.first_name} ${res.registration.last_name}`.trim();
    contact.email = res.registration.email;
    Object.assign(reg, { first_name: "", last_name: "", email: "", phone: "", website: "" });
  } catch (e) {
    Notify.create({
      type: "negative",
      message: e?.status === 429 ? "Too many tries — please wait a minute and try again." : "Couldn't register. Check your connection and try again.",
    });
  } finally {
    registering.value = false;
  }
};

const sendMessage = async () => {
  if (!open.value) return;
  sending.value = true;
  try {
    const res = await callApi({
      path: `/auditions/${props.audition.id}/contact-director`,
      method: "post",
      payload: { ...contact },
    });
    if (!res) return;
    messageSent.value = true;
  } catch (e) {
    Notify.create({
      type: "negative",
      message: e?.status === 429 ? "Too many messages — please wait a minute and try again." : "Couldn't send your message. Check your connection and try again.",
    });
  } finally {
    sending.value = false;
  }
};

const newMessage = async () => {
  contact.subject = "";
  contact.message = "";
  messageSent.value = false;
  await nextTick();
  contactForm.value?.resetValidation();
};
</script>

<style scoped>
.audition-signup {
  max-width: 900px;
  margin: 0 auto;
}

/* The fixed site header would cover the card when the page jumps to it. */
#register,
#contact-director {
  scroll-margin-top: 90px;
}

.hp {
  position: absolute;
  left: -10000px;
  width: 1px;
  height: 1px;
  opacity: 0;
}
</style>
