<template>
  <div class="director-audition q-pa-md">
    <div v-if="loading && !a" class="text-center q-pa-xl">
      <q-spinner size="2.5em" color="secondary" />
    </div>

    <q-banner v-else-if="loadError" rounded class="bg-red-1 text-negative">
      {{ loadError }}
      <template #action>
        <q-btn flat no-caps color="negative" label="Try again" @click="load" />
      </template>
    </q-banner>

    <template v-else-if="a">
      <!-- Where the page stands -->
      <q-card flat bordered class="q-mb-md">
        <q-card-section class="row items-start no-wrap q-gutter-sm">
          <q-icon :name="status.icon" :color="status.color" size="md" />
          <div class="col">
            <div class="text-subtitle1 text-weight-medium">{{ status.title }}</div>
            <div class="text-body2 text-grey-8">{{ status.message }}</div>
            <div v-if="hasPage" class="q-mt-sm row q-gutter-sm">
              <q-btn
                v-if="page.state === 'live'"
                outline
                dense
                no-caps
                color="secondary"
                :icon="matOpenInNew"
                label="Open the audition page"
                href="/audition"
                target="_blank"
              />
              <q-btn
                outline
                dense
                no-caps
                color="secondary"
                :icon="matVisibility"
                label="Preview"
                :href="previewUrl"
                target="_blank"
              />
            </div>
          </div>
        </q-card-section>

        <q-card-section v-if="build" class="q-pt-none">
          <q-banner v-if="build.state === 'styling'" dense rounded class="bg-blue-1">
            <template #avatar><q-spinner color="primary" /></template>
            The page is up with a plain design. Now restyling it from your poster — usually
            about a minute, longer when Google's AI is busy. You can leave this page.
          </q-banner>
          <q-banner v-else-if="build.state === 'styled' && justBuilt" dense rounded class="bg-green-1">
            <template #avatar><q-icon :name="matAutoAwesome" color="positive" /></template>
            Done — the page is restyled from your poster.
          </q-banner>
          <q-banner v-else-if="build.state === 'plain' && build.message && justBuilt" dense rounded class="bg-amber-1">
            <template #avatar><q-icon :name="matInfo" color="warning" /></template>
            {{ build.message }}
          </q-banner>
        </q-card-section>
      </q-card>

      <!-- When the page is shown -->
      <q-card flat bordered class="q-mb-md">
        <q-card-section>
          <div class="text-h6">When to show the audition page</div>
          <div class="text-caption text-grey-7">
            People can register and contact you only between these dates. Usually from now
            through your last audition or callback.
          </div>
        </q-card-section>
        <q-card-section class="row q-col-gutter-md q-pt-none">
          <div class="col-12 col-sm-6">
            <DateField v-model="a.display_date" label="Show from" />
          </div>
          <div class="col-12 col-sm-6">
            <DateField v-model="a.end_display_date" label="Show until" />
          </div>
        </q-card-section>
      </q-card>

      <AuditionFields
        class="director-fields"
        :audition="a"
        :show="show"
        :poster-url="show.poster_url || ''"
        :defaults="defaults"
      />

      <div class="q-mb-md">
        <AuditionFilesCard
          :api="manageApi"
          :enabled="!!a.id"
          :max-mb="limits.max_file_mb || 20"
          disabled-message="Save the audition details first (button below), then add the scripts and sides."
        />
      </div>

      <!-- Save -->
      <div class="save-bar q-pa-md row items-center q-gutter-sm">
        <div class="col text-caption text-grey-8">
          Saving builds the audition page from these details{{ aiAvailable ? " and your poster" : "" }}.
        </div>
        <q-btn
          color="secondary"
          unelevated
          no-caps
          size="md"
          :icon="matPublish"
          label="Save & build page"
          :loading="saving"
          :disable="offline"
          @click="save"
        />
      </div>
    </template>
  </div>
</template>

<script setup>
import {
  matAutoAwesome,
  matCheckCircle,
  matEventAvailable,
  matInfo,
  matOpenInNew,
  matPublish,
  matSchedule,
  matVisibility,
  matHistory,
} from "@quasar/extras/material-icons";
import { Notify } from "quasar";
import { addDays, formatISO } from "date-fns";
import { toPayload, withDefaults } from "src/assets/audition-form";
import AuditionFields from "src/components/AuditionFields.vue";
import AuditionFilesCard from "src/components/AuditionFilesCard.vue";
import DateField from "src/components/DateField.vue";
import { auditionManageApi, fetchAudition, fetchBuildStatus, saveAudition } from "src/director/api";
import { formatDate } from "src/director/format";
import { offline } from "src/director/state";
import { computed, onBeforeUnmount, ref, watch } from "vue";

const props = defineProps({
  showId: { type: Number, required: true },
});

// 401/403 are handled by DirectorShow (setup screen / "access ended").
const emit = defineEmits(["auth-error"]);

const a = ref(null);
const show = ref({});
const defaults = ref({});
const page = ref({ state: "none" });
const build = ref(null);
const previewUrl = ref("");
const aiAvailable = ref(false);
const limits = ref({});
const loading = ref(false);
const loadError = ref("");
const saving = ref(false);
const justBuilt = ref(false);

const manageApi = computed(() => auditionManageApi(props.showId));

const apply = (data) => {
  const isNew = !data.audition;
  a.value = withDefaults(data.audition, data.defaults, props.showId);
  if (isNew) {
    // A new audition page shows for a month unless changed (withDefaults
    // would make it today-only).
    a.value.end_display_date = formatISO(addDays(new Date(), 30), { representation: "date" });
  }
  show.value = data.show;
  defaults.value = data.defaults;
  page.value = data.page;
  build.value = data.build;
  previewUrl.value = data.preview_url;
  aiAvailable.value = data.ai_available;
  limits.value = data.limits || {};
};

const load = async () => {
  loading.value = true;
  loadError.value = "";
  try {
    apply(await fetchAudition(props.showId));
    if (build.value?.state === "styling") pollBuild();
  } catch (e) {
    if (e.status === 401 || e.status === 403) emit("auth-error", e);
    else loadError.value = e.message;
  } finally {
    loading.value = false;
  }
};

watch(() => props.showId, load, { immediate: true });

const hasPage = computed(() => ["live", "scheduled", "ended"].includes(page.value.state));

const status = computed(() => {
  const p = page.value;
  switch (p.state) {
    case "live":
      return {
        icon: matCheckCircle,
        color: "positive",
        title: "Your audition page is live",
        message: `On actseats.com/audition until ${formatDate(p.end_display_date, "EEEE, MMM d")}. Registrations show up in the Registrations tab.`,
      };
    case "scheduled":
      return {
        icon: matSchedule,
        color: "secondary",
        title: `Your audition page goes live ${formatDate(p.display_date, "EEEE, MMM d")}`,
        message: "Until then only the Preview link shows it.",
      };
    case "ended":
      return {
        icon: matHistory,
        color: "grey-7",
        title: `Your audition page closed ${formatDate(p.end_display_date, "MMM d")}`,
        message: "To reopen it, change “Show until” and save.",
      };
    default:
      return {
        icon: matEventAvailable,
        color: "grey-7",
        title: "No audition page yet",
        message: "Fill in the details below and tap “Save & build page”. The page is made for you.",
      };
  }
});

// ---- Build progress (the AI restyle runs on the server after the save) ----

let pollTimer = null;
let pollStarted = 0;
const stopPolling = () => {
  clearTimeout(pollTimer);
  pollTimer = null;
};
const pollBuild = () => {
  stopPolling();
  pollStarted = Date.now();
  const tick = async () => {
    try {
      const res = await fetchBuildStatus(props.showId);
      build.value = res.build;
    } catch (e) {
      if (e.status === 401 || e.status === 403) return emit("auth-error", e);
      // dropped poll — keep waiting
    }
    if (build.value?.state === "styling" && Date.now() - pollStarted < 10 * 60 * 1000) {
      pollTimer = setTimeout(tick, 4000);
    }
  };
  pollTimer = setTimeout(tick, 4000);
};
onBeforeUnmount(stopPolling);

const save = async () => {
  saving.value = true;
  try {
    const res = await saveAudition(props.showId, toPayload(a.value));
    if (res?.status !== "success") {
      Notify.create({ type: "negative", message: res?.message || "Couldn't save. Please try again." });
      return;
    }
    apply(res);
    justBuilt.value = true;
    Notify.create({
      type: "positive",
      message: page.value.state === "live" ? "Saved — your audition page is updated." : "Saved.",
    });
    if (build.value?.state === "styling") pollBuild();
  } catch (e) {
    if (e.status === 401 || e.status === 403) emit("auth-error", e);
    else Notify.create({ type: "negative", message: e.message });
  } finally {
    saving.value = false;
  }
};
</script>

<style scoped>
.director-audition {
  max-width: 1000px;
  margin: 0 auto;
}

/* AuditionFields pads each card itself; line it up with the cards here. */
.director-fields {
  margin: 0 -16px;
}

.save-bar {
  position: sticky;
  bottom: 0;
  z-index: 2;
  background: rgba(238, 238, 238, 0.96);
  border-top: 1px solid #ddd;
  margin: 0 -16px -16px;
}
</style>
