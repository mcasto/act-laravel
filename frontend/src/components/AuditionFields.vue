<template>
  <!-- The structured audition form's detail sections (show, sessions,
       location, roles, schedule, contact), shared by the admin Auditions
       page (AdminAuditionConfig.vue) and the director page's Audition tab.
       Edits the audition object in place (shape: assets/audition-form.js
       withDefaults()). Display dates, saving and the page HTML stay with
       each page. -->
  <div class="row">
    <!-- 1. Show — read from the show itself -->
    <div class="col-12 q-pa-md">
      <q-card flat bordered>
        <q-card-section>
          <div class="text-h6">Show</div>
          <div class="text-caption text-grey-7">
            From the show's own details — change them on the show, not here.
          </div>
        </q-card-section>
        <q-card-section class="row q-col-gutter-md">
          <div class="col-12 col-sm-3" v-if="posterUrl">
            <q-img :src="posterUrl" :alt="`${show.name} poster`" fit="contain" style="max-height: 260px" />
          </div>
          <div class="col">
            <div><b>Title:</b> {{ show.name }}</div>
            <div><b>Playwright:</b> {{ show.writer || "—" }}</div>
            <div><b>Director:</b> {{ show.director || "TBA" }}</div>
            <div class="q-mt-sm"><b>Synopsis:</b></div>
            <div class="text-body2" style="white-space: pre-line">
              {{ synopsisText || "— none yet (Show › Info) —" }}
            </div>
          </div>
        </q-card-section>
        <q-card-section>
          <q-input
            v-model="a.what_to_expect"
            type="textarea"
            autogrow
            outlined
            label="What to expect at auditions (optional)"
            :disable="disable"
          />
        </q-card-section>
      </q-card>
    </div>

    <!-- 2. Auditions -->
    <div class="col-12 q-pa-md">
      <q-card flat bordered>
        <q-card-section>
          <div class="text-h6">Auditions</div>
        </q-card-section>
        <q-card-section>
          <AuditionSessionList
            v-model="a.sessions"
            noun="Session"
            note-placeholder="Please plan to stay for the entire session"
            :disable="disable"
          />
        </q-card-section>
        <q-card-section>
          <div class="text-subtitle1">Callbacks (optional)</div>
          <AuditionSessionList v-model="a.callbacks" noun="Callback" :disable="disable" />
        </q-card-section>
        <q-card-section class="row q-col-gutter-md">
          <div v-if="outsideRegistration" class="col-12 col-md-6">
            <q-input
              v-model="a.registration_url"
              label="Outside registration form URL (optional)"
              hint="Leave blank to use the site's own registration form (recommended)"
              outlined
              dense
              :disable="disable"
            />
          </div>
          <div class="col-12" :class="{ 'col-md-6': outsideRegistration }">
            <q-input
              v-model="a.script_url"
              label="Script / excerpts link (optional)"
              :hint="outsideRegistration ? '' : 'Only if the script is online somewhere — uploaded files are listed on the page anyway'"
              outlined
              dense
              :disable="disable"
            />
          </div>
          <div v-if="outsideRegistration" class="col-12">
            <q-input
              v-model="a.registration_note"
              label="Registration note"
              hint="Shown only with an outside registration form"
              outlined
              dense
              :disable="disable"
            />
          </div>
        </q-card-section>
      </q-card>
    </div>

    <!-- 3. Location -->
    <div class="col-12 q-pa-md">
      <q-card flat bordered>
        <q-card-section class="row items-center">
          <div class="text-h6 col">Location</div>
          <q-btn
            v-if="a.location !== defaults.location"
            label="Use ACT's address"
            flat
            dense
            no-caps
            color="primary"
            :disable="disable"
            @click="a.location = defaults.location"
          />
        </q-card-section>
        <q-card-section>
          <q-input
            v-model="a.location"
            type="textarea"
            autogrow
            outlined
            hint="One line per line of the address; the first line is shown in bold"
            :disable="disable"
          />
        </q-card-section>
      </q-card>
    </div>

    <!-- 4. Roles -->
    <div class="col-12 q-pa-md">
      <q-card flat bordered>
        <q-card-section>
          <div class="text-h6">Roles</div>
          <div class="text-caption text-grey-7">
            The heading ("{{ rolesHeading }}") is worked out from how many there are.
          </div>
        </q-card-section>
        <q-card-section>
          <div
            v-for="(role, i) in a.roles"
            :key="role.id ?? `new-${i}`"
            class="row q-col-gutter-sm q-mb-md items-start"
          >
            <div class="col-12 col-sm-3">
              <q-input v-model="role.name" label="Name" outlined dense :disable="disable" />
            </div>
            <div class="col-12 col-sm-3">
              <q-input
                v-model="role.gender_age"
                label="Gender & age"
                placeholder="Woman, over 50"
                outlined
                dense
                :disable="disable"
              />
            </div>
            <div class="col">
              <q-input
                v-model="role.notes"
                label="Description"
                type="textarea"
                autogrow
                outlined
                dense
                :disable="disable"
              />
            </div>
            <div class="col-auto column">
              <q-btn flat round dense :icon="matArrowUpward" :disable="disable || i === 0" @click="move(i, -1)" />
              <q-btn
                flat
                round
                dense
                :icon="matArrowDownward"
                :disable="disable || i === a.roles.length - 1"
                @click="move(i, 1)"
              />
              <q-btn flat round dense :icon="matDelete" color="negative" :disable="disable" @click="a.roles.splice(i, 1)" />
            </div>
          </div>
          <q-btn
            :icon="matAdd"
            label="Add role"
            color="primary"
            flat
            dense
            no-caps
            :disable="disable"
            @click="a.roles.push({ name: '', gender_age: '', notes: '' })"
          />
        </q-card-section>
      </q-card>
    </div>

    <!-- 5. Schedule -->
    <div class="col-12 q-pa-md">
      <q-card flat bordered>
        <q-card-section>
          <div class="text-h6">Schedule</div>
        </q-card-section>
        <q-card-section class="row q-col-gutter-md items-start">
          <div class="col-12 col-sm-4 col-md-3">
            <DateField v-model="a.rehearsal_start_date" label="Rehearsals begin" :disable="disable" />
            <div class="text-caption text-grey-7 q-pl-sm">{{ weekday(a.rehearsal_start_date) }}</div>
          </div>
          <div class="col-auto">
            <TimeSelect v-model="a.rehearsal_start_time" label="At" :disable="disable" />
          </div>
          <div class="col-12">
            <q-input
              v-model="a.rehearsal_schedule"
              type="textarea"
              autogrow
              outlined
              label="Rehearsal schedule"
              placeholder="December 15, 17, 21, 22, 28 and 29 for 2–3 hours; January three to four days per week, TBA"
              :disable="disable"
            />
          </div>
          <div class="col-12">
            <b>Performance dates:</b>
            {{ defaults.performance_dates || "— no performances on the show yet —" }}
            <div class="text-caption text-grey-7">From the show's performances.</div>
          </div>
        </q-card-section>
      </q-card>
    </div>

    <!-- 6. Contact -->
    <div class="col-12 q-pa-md">
      <q-card flat bordered>
        <q-card-section class="row items-center">
          <div class="col">
            <div class="text-h6">Contact</div>
            <div class="text-caption text-grey-7">
              <template v-if="a.contacts === null">
                From the show's production team (director's user account and patron record).
              </template>
              <template v-else>Edited for this audition.</template>
            </div>
          </div>
          <q-btn
            v-if="a.contacts === null"
            label="Edit"
            :icon="matEdit"
            flat
            dense
            no-caps
            color="primary"
            :disable="disable"
            @click="editContacts"
          />
          <q-btn
            v-else
            label="Reset to show's director"
            flat
            dense
            no-caps
            color="primary"
            :disable="disable"
            @click="a.contacts = null"
          />
        </q-card-section>

        <q-card-section v-if="a.contacts === null">
          <div v-if="!defaults.contacts?.length" class="text-grey-7">
            No director on the show's production team yet — no contact will be shown.
          </div>
          <div v-for="(c, i) in defaults.contacts" :key="i" class="q-mb-sm">
            <b>{{ c.name }}</b><span v-if="c.title">, {{ c.title }}</span><br />
            WhatsApp/phone: {{ c.phone || "— not on their patron record —" }}<br />
            Email: {{ c.email || "—" }}
          </div>
        </q-card-section>

        <q-card-section v-else>
          <div v-for="(c, i) in a.contacts" :key="i" class="row q-col-gutter-sm q-mb-sm items-center">
            <div class="col-12 col-sm-3"><q-input v-model="c.name" label="Name" outlined dense :disable="disable" /></div>
            <div class="col-12 col-sm-2"><q-input v-model="c.title" label="Title" outlined dense :disable="disable" /></div>
            <div class="col-12 col-sm-3"><q-input v-model="c.phone" label="WhatsApp / phone" outlined dense :disable="disable" /></div>
            <div class="col"><q-input v-model="c.email" label="Email" type="email" outlined dense :disable="disable" /></div>
            <div class="col-auto">
              <q-btn flat round dense :icon="matDelete" color="negative" :disable="disable" @click="a.contacts.splice(i, 1)" />
            </div>
          </div>
          <q-btn
            :icon="matAdd"
            label="Add contact"
            color="primary"
            flat
            dense
            no-caps
            :disable="disable"
            @click="a.contacts.push({ name: '', title: '', phone: '', email: '' })"
          />
        </q-card-section>
      </q-card>
    </div>
  </div>
</template>

<script setup>
import { matAdd, matArrowDownward, matArrowUpward, matDelete, matEdit } from "@quasar/extras/material-icons";
import { cloneDeep } from "lodash-es";
import { weekday } from "src/assets/audition-form";
import AuditionSessionList from "src/components/AuditionSessionList.vue";
import DateField from "src/components/DateField.vue";
import TimeSelect from "src/components/TimeSelect.vue";
import { computed, toRef } from "vue";

const props = defineProps({
  // withDefaults() output — edited in place
  audition: { type: Object, required: true },
  // {name, writer, director, info}
  show: { type: Object, required: true },
  posterUrl: { type: String, default: "" },
  // {contacts, location, registration_note, performance_dates}
  defaults: { type: Object, default: () => ({}) },
  disable: { type: Boolean, default: false },
  // Admin only: an outside registration form URL + its note. The director
  // page always uses the site's own registration form.
  outsideRegistration: { type: Boolean, default: false },
});

const a = toRef(props, "audition");

// shows.info may be plain text or simple HTML.
const synopsisText = computed(() => {
  const div = document.createElement("div");
  div.innerHTML = (props.show.info || "").replace(/<br\s*\/?>|<\/p>/gi, "\n");
  return div.textContent.trim();
});

const NUMBER_WORDS = ["", "One", "Two", "Three", "Four", "Five", "Six", "Seven", "Eight", "Nine", "Ten", "Eleven", "Twelve"];
const rolesHeading = computed(() => {
  const n = a.value.roles.filter((r) => r.name).length || a.value.roles.length;
  return n ? `${NUMBER_WORDS[n] ?? n} ${n === 1 ? "Role" : "Roles"}` : "Four Roles";
});

const move = (i, dir) => {
  const roles = a.value.roles;
  [roles[i], roles[i + dir]] = [roles[i + dir], roles[i]];
};

const editContacts = () => {
  a.value.contacts = cloneDeep(props.defaults.contacts || []);
  if (!a.value.contacts.length) {
    a.value.contacts.push({ name: props.show.director || "", title: "Director", phone: "", email: "" });
  }
};
</script>
