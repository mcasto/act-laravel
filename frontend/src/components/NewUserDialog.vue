<template>
  <q-dialog v-model="model.visible">
    <q-card>
      <q-toolbar class="bg-primary text-white">
        <q-toolbar-title>
          New User
        </q-toolbar-title>
      </q-toolbar>
      <q-card-section>
        <q-form @submit.prevent="$emit('create', model)">
          <div class="column q-gutter-y-sm">
            <q-input
              type="text"
              label="Name"
              v-model="model.user.name"
              dense
              outlined
              autocomplete="username"
              required
            ></q-input>
            <q-input
              type="email"
              label="Email"
              v-model="model.user.email"
              dense
              outlined
              autocomplete="username"
              required
            ></q-input>
            <q-input
              :type="showPass ? 'text' : 'password'"
              label="Password"
              autocomplete="new-password"
              v-model="model.user.password"
              dense
              outlined
              required
            >
              <template #append>
                <q-btn
                  flat
                  round
                  :icon="showPass ? matVisibilityOff : matVisibility"
                  @click="showPass = !showPass"
                  tabindex="-1"
                ></q-btn>
              </template>
            </q-input>
            <q-input
              :type="showPass ? 'text' : 'password'"
              label="Confirm Password"
              autocomplete="new-password"
              v-model="confirmPassword"
              dense
              outlined
              :rules="[rules.confirmPassword]"
            >
            </q-input>
            <q-btn
              label="Generate Password"
              :icon="matAutorenew"
              type="button"
              flat
              dense
              no-caps
              color="primary"
              class="self-start"
              @click="onGenerate"
            ></q-btn>
          </div>
          <div class="flex justify-between">
            <q-btn
              type="button"
              label="Cancel"
              color="negative"
              @click="model.visible = false"
            ></q-btn>
            <q-btn type="submit" label="Create" color="positive"></q-btn>
          </div>
        </q-form>
      </q-card-section>
    </q-card>
  </q-dialog>
</template>

<script setup>
import {
  matAutorenew,
  matVisibility,
  matVisibilityOff,
} from "@quasar/extras/material-icons";
import generatePassword from "src/assets/generate-password";
import { ref, watch } from "vue";

const model = defineModel();
const emits = defineEmits(["create"]);

const confirmPassword = ref(null);
const showPass = ref(false);

// This component outlives each opening of the dialog, so start every new user
// with a clean confirmation.
watch(
  () => model.value.visible,
  () => {
    confirmPassword.value = null;
    showPass.value = false;
  },
);

const onGenerate = () => {
  const generated = generatePassword();
  model.value.user.password = generated;
  confirmPassword.value = generated;
  showPass.value = true;
};

const rules = {
  confirmPassword: (v) =>
    v == model.value.user.password || "Must match password",
};
</script>
