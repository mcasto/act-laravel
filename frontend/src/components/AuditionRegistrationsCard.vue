<template>
  <q-card flat bordered>
    <q-card-section class="row items-center q-gutter-sm">
      <div class="col-12 col-sm">
        <div class="text-h6">
          Registrations
          <q-badge v-if="registrations.length" color="primary" class="q-ml-xs">{{ registrations.length }}</q-badge>
        </div>
        <div class="text-caption text-grey-7">People who registered on the audition page.</div>
      </div>
      <q-btn
        unelevated
        color="primary"
        no-caps
        :icon="matEmail"
        label="Email all"
        :disable="readonly || !registrations.length"
        @click="openEmail(registrations, false)"
      />
      <q-btn
        outline
        color="primary"
        no-caps
        :icon="matDownload"
        label="CSV"
        :loading="downloading"
        :disable="!registrations.length"
        @click="downloadCsv"
      >
        <q-tooltip>Download as a spreadsheet</q-tooltip>
      </q-btn>
      <q-btn flat round dense :icon="matRefresh" color="grey-8" :loading="loading" @click="load">
        <q-tooltip>Refresh</q-tooltip>
      </q-btn>
    </q-card-section>

    <q-card-section v-if="registrations.length > 8" class="q-pt-none">
      <q-input v-model="search" dense outlined clearable placeholder="Search name, email or phone">
        <template #prepend><q-icon :name="matSearch" /></template>
      </q-input>
    </q-card-section>

    <q-list v-if="filtered.length" separator>
      <q-item v-for="r in filtered" :key="r.id">
        <q-item-section>
          <q-item-label class="text-weight-medium">{{ r.first_name }} {{ r.last_name }}</q-item-label>
          <q-item-label caption class="text-grey-9">
            <a :href="`mailto:${r.email}`">{{ r.email }}</a>
          </q-item-label>
          <q-item-label caption class="text-grey-9">
            <a v-if="whatsappLink(r.phone)" :href="whatsappLink(r.phone)" target="_blank" rel="noopener">
              {{ r.phone }}
            </a>
            <span v-else>{{ r.phone }}</span>
          </q-item-label>
          <q-item-label caption>
            Registered {{ when(r.registered_at) }}
            <template v-if="r.updated_at && r.updated_at !== r.registered_at && when(r.updated_at) !== when(r.registered_at)">
              · updated {{ when(r.updated_at) }}
            </template>
          </q-item-label>
        </q-item-section>
        <q-item-section side top>
          <div class="row no-wrap">
            <q-btn flat round dense :icon="matEmail" color="primary" :disable="readonly" @click="openEmail([r], true)">
              <q-tooltip>Email {{ r.first_name }}</q-tooltip>
            </q-btn>
            <q-btn flat round dense :icon="matDelete" color="negative" :disable="readonly" @click="remove(r)">
              <q-tooltip>Remove</q-tooltip>
            </q-btn>
          </div>
        </q-item-section>
      </q-item>
    </q-list>

    <q-card-section v-else class="text-grey-7">
      <q-spinner v-if="loading && !registrations.length" color="primary" />
      <template v-else-if="search">No one matches “{{ search }}”.</template>
      <template v-else>No one has registered yet.</template>
    </q-card-section>

    <RegistrantEmailDialog
      v-model="emailOpen"
      :api="api"
      :recipients="emailTo"
      :single="emailSingle"
      :show-name="showName"
      :reply-note="replyNote"
    />
  </q-card>
</template>

<script setup>
import { matDelete, matDownload, matEmail, matRefresh, matSearch } from "@quasar/extras/material-icons";
import { format, isValid, parseISO } from "date-fns";
import { Dialog, Notify } from "quasar";
import { whatsappLink } from "src/assets/audition-manage-api";
import RegistrantEmailDialog from "src/components/RegistrantEmailDialog.vue";
import { computed, onMounted, ref, watch } from "vue";

const props = defineProps({
  api: { type: Object, required: true },
  readonly: { type: Boolean, default: false },
  showName: { type: String, default: "" },
  replyNote: { type: String, default: "" },
});

const emit = defineEmits(["count"]);

const registrations = ref([]);
const loading = ref(false);
const downloading = ref(false);
const search = ref("");

const load = async () => {
  loading.value = true;
  try {
    registrations.value = await props.api.listRegistrations();
    emit("count", registrations.value.length);
  } catch (e) {
    Notify.create({ type: "negative", message: e.message });
  } finally {
    loading.value = false;
  }
};

onMounted(load);
watch(() => props.api, load);
defineExpose({ load });

const filtered = computed(() => {
  const q = (search.value || "").trim().toLowerCase();
  if (!q) return registrations.value;
  return registrations.value.filter((r) =>
    `${r.first_name} ${r.last_name} ${r.email} ${r.phone}`.toLowerCase().includes(q),
  );
});

const when = (iso) => {
  const d = iso ? parseISO(iso) : null;
  return d && isValid(d) ? format(d, "MMM d, h:mm a") : "";
};

const emailOpen = ref(false);
const emailTo = ref([]);
const emailSingle = ref(false);
const openEmail = (list, single) => {
  emailTo.value = list;
  emailSingle.value = single;
  emailOpen.value = true;
};

const downloadCsv = async () => {
  downloading.value = true;
  try {
    await props.api.downloadCsv();
  } catch (e) {
    Notify.create({ type: "negative", message: e.message });
  } finally {
    downloading.value = false;
  }
};

const remove = (r) => {
  Dialog.create({
    title: "Remove registration?",
    message: `Remove ${r.first_name} ${r.last_name} from the list? If they register again, they'll be back.`,
    cancel: true,
    persistent: true,
  }).onOk(async () => {
    try {
      await props.api.deleteRegistration(r.id);
      registrations.value = registrations.value.filter((x) => x.id !== r.id);
      emit("count", registrations.value.length);
    } catch (e) {
      Notify.create({ type: "negative", message: e.message });
    }
  });
};
</script>
