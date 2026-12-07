<template>
  <div v-if="a">
    <q-form @submit.prevent="store.saveAuditionConfig" ref="formRef">
      <div class="row">
        <div class="col-12 text-center text-h6">
          Audition Config for {{ show.name }}
        </div>

        <div class="col-12 col-md-6 q-pa-md">
          <DateField v-model="a.display_date" label="Start Display" :disable="isReadOnly" />
        </div>
        <div class="col-12 col-md-6 q-pa-md">
          <DateField v-model="a.end_display_date" label="End Display" :disable="isReadOnly" />
        </div>

        <div class="col-12 q-px-md row items-center q-gutter-x-md">
          <q-btn
            :icon="matContentCopy"
            label="Copy preview link"
            color="primary"
            outline
            dense
            no-caps
            :disable="!previewUrl"
            @click="copyPreviewLink"
          />
          <div class="col text-caption text-grey-7">
            <a v-if="previewUrl" :href="previewUrl" target="_blank">{{ previewUrl }}</a>
            <div>
              Shows this show's saved audition page, whatever the display
              dates. Anyone with the link can see it.
            </div>
          </div>
          <div class="no-wrap">
            <q-btn label="Reset" @click="store.getAuditionConfig" color="negative" />
            <q-btn
              type="submit"
              label="Save"
              color="positive"
              class="q-ml-md text-black"
              :disable="isReadOnly"
            />
          </div>
        </div>

        <AuditionFields
          :audition="a"
          :show="show"
          :poster-url="posterUrl"
          :defaults="defaults"
          :disable="isReadOnly"
          outside-registration
        />

        <!-- Page HTML -->
        <div class="col-12 q-pa-md">
          <div class="row items-center q-gutter-sm">
            <div class="text-h6 col">Audition Page</div>
            <q-btn
              :icon="matAutoAwesome"
              label="Build with AI"
              color="primary"
              unelevated
              no-caps
              :loading="generating === 'ai'"
              :disable="isReadOnly || !!generating || !aiAvailable"
              @click="generate('ai')"
            >
              <q-tooltip v-if="!aiAvailable">GEMINI_API_KEY isn't set on the server</q-tooltip>
            </q-btn>
            <q-btn
              label="Build without AI"
              color="primary"
              outline
              no-caps
              :loading="generating === 'plain'"
              :disable="isReadOnly || !!generating"
              @click="generate('plain')"
            />
          </div>
          <div class="text-caption text-grey-7 q-mb-sm">
            <b>Build with AI</b> sends the details above and the poster to Google Gemini, which
            designs the page from the poster's colors. It usually takes about a minute, and longer
            when Google is busy (it retries on its own). <b>Build without AI</b> makes a plain
            version instantly. Either one replaces what's in the editor below; nothing is saved
            until you click Save.
          </div>
          <q-banner v-if="generating === 'ai'" dense class="bg-blue-1 q-mb-sm">
            <template #avatar><q-spinner color="primary" /></template>
            Asking Gemini… {{ elapsed }}s. You can keep editing below, but changes made now
            won't be in this version.
          </q-banner>

          <q-editor
            v-model="a.html"
            :toolbar="auditionToolbar"
            :fonts="auditionFonts"
            max-height="35vh"
            :disable="isReadOnly"
          />
        </div>
      </div>
      <div class="flex justify-end q-pa-md">
        <q-btn label="Reset" @click="store.getAuditionConfig" color="negative" />
        <q-btn type="submit" label="Save" color="positive" class="q-ml-md text-black" :disable="isReadOnly" />
      </div>
    </q-form>

    <div class="row">
      <div class="col-12 q-pa-md">
        <AuditionFilesCard
          :api="manageApi"
          :readonly="isReadOnly"
          :enabled="!!a.id"
          disabled-message="Save the audition first, then add the scripts and sides."
        />
      </div>
      <div class="col-12 q-pa-md">
        <AuditionRegistrationsCard
          :api="manageApi"
          :readonly="isReadOnly"
          :show-name="show.name"
          reply-note="Replies go to the show's director."
        />
      </div>
    </div>
  </div>
</template>

<script setup>
import { matAutoAwesome, matContentCopy } from "@quasar/extras/material-icons";
import { Dialog, Notify } from "quasar";
import callApi from "src/assets/call-api";
import { auditionFonts, auditionToolbar, posterFor } from "src/assets/audition-editor";
import { makeAuditionManageApi } from "src/assets/audition-manage-api";
import { toPayload } from "src/assets/audition-form";
import getPermissionLevel from "src/assets/get-permission-level";
import AuditionFilesCard from "src/components/AuditionFilesCard.vue";
import AuditionRegistrationsCard from "src/components/AuditionRegistrationsCard.vue";
import AuditionFields from "src/components/AuditionFields.vue";
import DateField from "src/components/DateField.vue";
import { useStore } from "src/stores/store";
import { computed, onBeforeUnmount, ref } from "vue";

const store = useStore();

const a = computed(() => store.admin.audition);
const show = computed(() => store.admin.show || {});
const defaults = computed(() => store.admin.auditionDefaults || {});
const aiAvailable = computed(() => !!store.admin.auditionAiAvailable);

const isReadOnly = computed(() => getPermissionLevel(store.admin.user, "auditions") === "read-only");

const formRef = ref(null);

// Scripts/sides + registrations (same endpoints the director page uses).
const manageApi = computed(() =>
  makeAuditionManageApi({
    base: `/api/admin/auditions/${show.value.id}`,
    token: () => store.admin.user?.token,
  }),
);

const posterUrl = computed(() => posterFor(show.value.poster).url);

const previewUrl = computed(() =>
  store.admin.auditionPreviewUid
    ? `${window.location.origin}/audition/preview/${store.admin.auditionPreviewUid}`
    : "",
);

const copyPreviewLink = async () => {
  try {
    await navigator.clipboard.writeText(previewUrl.value);
    Notify.create({ type: "positive", message: "Preview link copied" });
  } catch {
    Notify.create({ type: "negative", message: "Couldn't copy to the clipboard in this browser." });
  }
};

// ---- Generating the page HTML ----

const generating = ref(null); // 'ai' | 'plain' | null
const elapsed = ref(0);
let timer = null;
let cancelled = false;

onBeforeUnmount(() => {
  cancelled = true;
  clearInterval(timer);
});

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

const confirmReplace = () =>
  new Promise((resolve) => {
    if (!a.value.html?.trim()) return resolve(true);
    Dialog.create({
      title: "Replace the page?",
      message: "This replaces the audition page currently in the editor (the saved one changes only when you Save).",
      cancel: true,
      persistent: true,
    })
      .onOk(() => resolve(true))
      .onCancel(() => resolve(false));
  });

const showError = (res) => {
  const busy = res?.code === "busy";
  Notify.create({
    type: busy ? "warning" : "negative",
    message: res?.message || "Couldn't build the page. Try again.",
    timeout: busy ? 15000 : 8000,
    actions: busy
      ? [
          { label: "Build without AI", color: "black", handler: () => generate("plain") },
          { label: "Dismiss", color: "black" },
        ]
      : [{ label: "Dismiss", color: "white" }],
  });
};

const applyHtml = (html, engine) => {
  a.value.html = html;
  Notify.create({
    type: "positive",
    message:
      engine === "ai"
        ? "Gemini's page is in the editor. Check it over (preview link shows it after Save), then Save."
        : "Plain page is in the editor. Check it over, then Save.",
  });
};

const generate = async (engine) => {
  if (generating.value) return;
  if (!(await confirmReplace())) return;

  generating.value = engine;
  elapsed.value = 0;
  clearInterval(timer);
  timer = setInterval(() => elapsed.value++, 1000);

  try {
    let res = await callApi({
      path: "/audition/generate-html",
      method: "post",
      payload: { ...toPayload(a.value), engine },
      useAuth: true,
      showError: false,
    });

    // AI runs on the server after the reply; poll until it's done (Gemini
    // can take several minutes when it's overloaded and retrying).
    const token = res?.token;
    const started = Date.now();
    while (res?.status === "pending" && !cancelled) {
      if (Date.now() - started > 10 * 60 * 1000) {
        res = {
          status: "error",
          code: "busy",
          message: "Gemini hasn't answered after 10 minutes. Try again later, or use Build without AI.",
        };
        break;
      }
      await sleep(4000);
      try {
        res = await callApi({
          path: `/audition/generate-html/${token}`,
          method: "get",
          useAuth: true,
          showError: false,
        });
      } catch {
        // A dropped poll is fine — keep waiting.
        res = { status: "pending" };
      }
    }

    if (cancelled) return;

    if (res?.status === "success") {
      applyHtml(res.html, engine);
    } else {
      showError(res);
    }
  } catch (e) {
    showError({ message: e?.json?.message || "Couldn't reach the server. Try again." });
  } finally {
    generating.value = null;
    clearInterval(timer);
  }
};
</script>
