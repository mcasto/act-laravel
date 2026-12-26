<template>
  <q-card flat bordered>
    <q-card-section class="row items-center q-gutter-sm">
      <div class="col">
        <div class="text-h6">Scripts &amp; sides</div>
        <div class="text-caption text-grey-7">
          Listed on the audition page for anyone to download, and linked in each registrant's
          confirmation email. PDF or Word, up to {{ maxMb }} MB each.
        </div>
      </div>
      <q-btn
        color="primary"
        unelevated
        no-caps
        :icon="matUploadFile"
        label="Add files"
        :loading="uploading"
        :disable="readonly || !enabled"
        @click="picker.click()"
      />
      <input
        ref="picker"
        type="file"
        multiple
        accept=".pdf,.doc,.docx,application/pdf"
        style="display: none"
        @change="upload"
      />
    </q-card-section>

    <q-card-section v-if="!enabled" class="q-pt-none text-grey-7">
      {{ disabledMessage }}
    </q-card-section>

    <q-list v-else-if="files.length" separator class="q-pb-sm">
      <q-item v-for="f in files" :key="f.id">
        <q-item-section avatar>
          <q-icon :name="matDescription" color="grey-7" />
        </q-item-section>
        <q-item-section>
          <q-item-label>
            <a :href="f.url" target="_blank" rel="noopener">{{ f.name }}</a>
          </q-item-label>
          <q-item-label caption>{{ fileSize(f.size) }}</q-item-label>
        </q-item-section>
        <q-item-section side>
          <q-btn flat round dense :icon="matDelete" color="negative" :disable="readonly" @click="remove(f)">
            <q-tooltip>Remove</q-tooltip>
          </q-btn>
        </q-item-section>
      </q-item>
    </q-list>

    <q-card-section v-else class="q-pt-none text-grey-7">
      <q-spinner v-if="loading" color="primary" />
      <template v-else>No files yet.</template>
    </q-card-section>
  </q-card>
</template>

<script setup>
import { matDelete, matDescription, matUploadFile } from "@quasar/extras/material-icons";
import { Dialog, Notify } from "quasar";
import { fileSize } from "src/assets/audition-manage-api";
import { onMounted, ref, watch } from "vue";

const props = defineProps({
  // makeAuditionManageApi(...)
  api: { type: Object, required: true },
  readonly: { type: Boolean, default: false },
  // false until the audition has been saved (files hang off it)
  enabled: { type: Boolean, default: true },
  disabledMessage: { type: String, default: "Save the audition first, then add the scripts and sides." },
  maxMb: { type: Number, default: 20 },
});

const files = ref([]);
const loading = ref(false);
const uploading = ref(false);
const picker = ref(null);

const load = async () => {
  if (!props.enabled) return;
  loading.value = true;
  try {
    files.value = await props.api.listFiles();
  } catch (e) {
    Notify.create({ type: "negative", message: e.message });
  } finally {
    loading.value = false;
  }
};

onMounted(load);
watch(() => [props.api, props.enabled], load);

// One at a time, so each file's error (too big, wrong type) is reported on its own.
const upload = async (event) => {
  const chosen = [...(event.target.files || [])];
  event.target.value = "";
  if (!chosen.length) return;

  uploading.value = true;
  let added = 0;
  for (const file of chosen) {
    if (file.size > props.maxMb * 1024 * 1024) {
      Notify.create({ type: "negative", message: `${file.name} is too big (${props.maxMb} MB at most).` });
      continue;
    }
    try {
      files.value = await props.api.uploadFile(file);
      added++;
    } catch (e) {
      Notify.create({ type: "negative", message: `${file.name}: ${e.message}` });
    }
  }
  uploading.value = false;

  if (added) {
    Notify.create({ type: "positive", message: added === 1 ? "File added." : `${added} files added.` });
  }
};

const remove = (f) => {
  Dialog.create({
    title: "Remove file?",
    message: `Remove “${f.name}”? It disappears from the audition page, and its links in emails already sent stop working.`,
    cancel: true,
    persistent: true,
  }).onOk(async () => {
    try {
      files.value = await props.api.deleteFile(f.id);
    } catch (e) {
      Notify.create({ type: "negative", message: e.message });
    }
  });
};
</script>
