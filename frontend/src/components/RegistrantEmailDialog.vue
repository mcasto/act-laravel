<template>
  <q-dialog v-model="model" persistent :maximized="$q.screen.lt.sm">
    <q-card style="width: 700px; max-width: 95vw">
      <q-card-section>
        <div class="text-h6">{{ recipients.length === 1 && single ? "Email Registrant" : "Email Registrants" }}</div>
        <div class="text-caption text-grey-7">{{ showName }} auditions</div>
      </q-card-section>

      <q-card-section class="q-pt-none">
        <div class="q-mb-sm">
          <strong>To:</strong>
          <template v-if="single && recipients.length === 1">
            {{ recipients[0].first_name }} {{ recipients[0].last_name }} ({{ recipients[0].email }})
          </template>
          <template v-else>
            all {{ recipients.length }} registrant{{ recipients.length === 1 ? "" : "s" }}
          </template>
        </div>

        <q-input v-model="subject" label="Subject" outlined dense class="q-mb-md" />

        <q-editor
          v-model="body"
          min-height="10rem"
          :toolbar="[
            ['bold', 'italic', 'underline'],
            ['unordered', 'ordered'],
            ['link'],
            ['undo', 'redo'],
          ]"
        />

        <div class="text-caption text-grey-7 q-mt-sm">
          Each registrant gets their own email, starting with "Hello [first name],".
          {{ replyNote }}
        </div>
      </q-card-section>

      <q-card-actions align="right">
        <q-btn flat label="Cancel" v-close-popup :disable="sending" />
        <q-btn
          unelevated
          color="primary"
          no-caps
          :label="single ? 'Send' : `Send to ${recipients.length}`"
          :loading="sending"
          :disable="!canSend"
          @click="send"
        />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>

<script setup>
import { Notify, useQuasar } from "quasar";
import { computed, ref, watch } from "vue";

const $q = useQuasar();
const model = defineModel({ type: Boolean });

const props = defineProps({
  api: { type: Object, required: true },
  // [{id, first_name, last_name, email}]
  recipients: { type: Array, default: () => [] },
  // true = emailing one person (from their row)
  single: { type: Boolean, default: false },
  showName: { type: String, default: "" },
  replyNote: { type: String, default: "" },
});

const subject = ref("");
const body = ref("");
const sending = ref(false);

watch(model, (visible) => {
  if (!visible) return;
  subject.value = `${props.showName} auditions`.trim();
  body.value = "";
});

// q-editor leaves markup like "<br>" behind when cleared.
const bodyHasText = computed(() => body.value.replace(/<[^>]*>|&nbsp;/g, "").trim() !== "");

const canSend = computed(() => props.recipients.length > 0 && !!subject.value.trim() && bodyHasText.value);

const send = async () => {
  sending.value = true;
  try {
    const result = await props.api.emailRegistrants({
      registration_ids: props.recipients.map((r) => r.id),
      subject: subject.value.trim(),
      body: body.value,
    });

    if (result.failed?.length) {
      Notify.create({
        type: "warning",
        message: `Sent ${result.sent}. Couldn't send to: ${result.failed.join(", ")}`,
        timeout: 0,
        actions: [{ label: "OK", color: "white" }],
      });
    } else {
      Notify.create({
        type: "positive",
        message: `Email sent to ${result.sent} registrant${result.sent === 1 ? "" : "s"}.`,
      });
    }
    model.value = false;
  } catch (e) {
    Notify.create({ type: "negative", message: e.message });
  } finally {
    sending.value = false;
  }
};
</script>
