<template>
  <q-dialog
    :model-value="modelValue"
    @update:model-value="emit('update:modelValue', $event)"
    @show="onShow"
  >
    <q-card style="width: 560px; max-width: 95vw;">
      <q-card-section class="row items-center bg-secondary text-white">
        <div>
          <div class="text-h6">Director Page Devices</div>
          <div class="text-caption">{{ user?.name }} ({{ user?.email }})</div>
        </div>
        <q-space />
        <q-btn :icon="matClose" flat round dense v-close-popup />
      </q-card-section>

      <q-card-section>
        <div class="text-caption text-grey-7 q-mb-md">
          To give {{ user?.name }} access, add them under <b>Shows &rarr; edit the show
          &rarr; gear menu &rarr; Production Team Access</b> and click the email icon by
          their name.
        </div>
        <div class="row items-center q-mb-sm">
          <div class="text-subtitle1">Connected devices</div>
          <q-space />
          <q-btn :icon="matRefresh" flat round dense :loading="loadingDevices" @click="loadDevices">
            <q-tooltip>Refresh</q-tooltip>
          </q-btn>
        </div>

        <div v-if="!loadingDevices && devices.length === 0" class="text-grey text-caption">
          No devices connected.
        </div>

        <q-list v-else separator dense>
          <q-item v-for="device in devices" :key="device.id">
            <q-item-section>
              <q-item-label>{{ device.device_name }}</q-item-label>
              <q-item-label caption>
                Connected {{ formatDateTime(device.paired_at) }} ·
                Last used {{ device.last_used_at ? formatDateTime(device.last_used_at) : "never" }}
              </q-item-label>
            </q-item-section>
            <q-item-section side>
              <q-btn
                label="Revoke"
                color="negative"
                flat
                dense
                no-caps
                @click="revoke(device)"
              />
            </q-item-section>
          </q-item>
        </q-list>
      </q-card-section>
    </q-card>
  </q-dialog>
</template>

<script setup>
import { matClose, matRefresh } from "@quasar/extras/material-icons";
import { Dialog, Notify } from "quasar";
import { ref } from "vue";
import callApi from "src/assets/call-api";

const props = defineProps({
  modelValue: Boolean,
  user: Object,
});
const emit = defineEmits(["update:modelValue"]);

const devices = ref([]);
const loadingDevices = ref(false);

const formatDateTime = (iso) =>
  new Date(iso).toLocaleString([], {
    month: "short",
    day: "numeric",
    year: "numeric",
    hour: "numeric",
    minute: "2-digit",
  });

const errorMessage = (error) =>
  error?.json?.message || error?.message || "Something went wrong.";

const onShow = () => {
  devices.value = [];
  loadDevices();
};

const loadDevices = async () => {
  if (!props.user) return;
  loadingDevices.value = true;
  try {
    devices.value =
      (await callApi({
        path: `/users/${props.user.id}/app-devices`,
        method: "get",
        useAuth: true,
      })) || [];
  } catch (error) {
    Notify.create({ type: "negative", message: errorMessage(error) });
  } finally {
    loadingDevices.value = false;
  }
};

const revoke = (device) => {
  Dialog.create({
    title: "Revoke this device?",
    message: `The director page on "${device.device_name}" will be signed out, and any link already emailed to ${props.user.name} stops working. ${props.user.name}'s admin login isn't affected.`,
    cancel: true,
    persistent: true,
  }).onOk(async () => {
    try {
      const response = await callApi({
        path: `/users/${props.user.id}/app-devices/${device.id}`,
        method: "delete",
        useAuth: true,
      });
      if (!response) return;
      devices.value = devices.value.filter((d) => d.id !== device.id);
      Notify.create({ type: "positive", message: "Device revoked" });
    } catch (error) {
      Notify.create({ type: "negative", message: errorMessage(error) });
    }
  });
};
</script>
