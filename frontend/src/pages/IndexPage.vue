<template>
  <div>
    <div v-if="store.announcement?.status">
      <div v-html="store.announcement?.html"></div>
    </div>

    <q-separator class="q-mt-sm" v-if="store.announcement"></q-separator>

    <template v-if="hasCurrent || hasUpcoming">
      <current-show v-if="hasCurrent"></current-show>
      <upcoming-carousel v-if="hasUpcoming"></upcoming-carousel>
    </template>

    <div v-else>
      <q-img
        src="/images/saving-your-seat.jpeg"
        fit="cover"
        class="full-height"
        :ratio="1508 / 944"
      />
    </div>
  </div>
</template>

<script setup>
import CurrentShow from "src/components/CurrentShow.vue";
import UpcomingCarousel from "src/components/UpcomingCarousel.vue";
import { useStore } from "src/stores/store";
import { computed } from "vue";

const store = useStore();

const hasCurrent = computed(() => !!store.home?.currentShow);
const hasUpcoming = computed(() => (store.home?.upcomingShows?.length ?? 0) > 0);
</script>
