<template>
  <section class="upcoming">
    <div class="upcoming-header">
      <h2 class="upcoming-title">Upcoming Shows</h2>
      <div v-if="canScroll" class="upcoming-arrows">
        <q-btn
          round
          unelevated
          color="primary"
          :icon="matChevronLeft"
          aria-label="Previous shows"
          :disable="atStart"
          @click="scrollCards(-1)"
        />
        <q-btn
          round
          unelevated
          color="primary"
          :icon="matChevronRight"
          aria-label="Next shows"
          :disable="atEnd"
          @click="scrollCards(1)"
        />
      </div>
    </div>

    <div ref="track" class="upcoming-track" @scroll.passive="updateArrows">
      <article v-for="show of shows" :key="show.id" class="upcoming-card">
        <div
          class="upcoming-label"
          :class="show.audition ? 'bg-accent text-dark' : 'bg-secondary text-white'"
        >
          {{ show.audition ? "Now Auditioning!" : "Coming Soon" }}
        </div>

        <div class="upcoming-poster">
          <poster-with-banner
            v-if="show.poster"
            :src="POSTER_BASE_URL + show.poster"
            :alt="`${show.name} poster`"
            max-height="var(--poster-height)"
            :sold-out="isShowSoldOut(show)"
          />
        </div>

        <div class="upcoming-name">{{ show.name }}</div>
        <div v-if="performanceMonth(show)">{{ performanceMonth(show) }}</div>
        <div v-if="show.ticket_sales_start && !show.tentative">
          <span class="text-bold">Tickets On Sale:</span>
          {{ formatMonth(show.ticket_sales_start) }}
        </div>

        <div class="upcoming-actions">
          <q-btn
            label="Details"
            :icon="matInfo"
            outline
            color="secondary"
            @click="store.openShowDetails(show.slug)"
          />
          <q-btn
            v-if="show.audition"
            label="Audition"
            unelevated
            color="secondary"
            to="/audition"
          />
        </div>
      </article>
    </div>
  </section>
</template>

<script setup>
import {
  matChevronLeft,
  matChevronRight,
  matInfo,
} from "@quasar/extras/material-icons";
import { POSTER_BASE_URL } from "src/assets/constants";
import { format, parseISO } from "date-fns";
import { useStore } from "src/stores/store";
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import PosterWithBanner from "src/components/PosterWithBanner.vue";

const store = useStore();

const shows = computed(() => store.home?.upcomingShows ?? []);

const isShowSoldOut = (show) => {
  const perfs = show.performances ?? [];
  return perfs.length > 0 && perfs.every((p) => p.sold_out);
};

const formatMonth = (date) => format(parseISO(date), "MMM y");

const performanceMonth = (show) => {
  const [first] = (show.performances ?? []).map(({ date }) => date).sort();
  return first ? formatMonth(first) : "";
};

const track = ref(null);
const canScroll = ref(false);
const atStart = ref(true);
const atEnd = ref(true);

// 1px of slack: scroll positions can be fractional on scaled displays.
const updateArrows = () => {
  const el = track.value;
  if (!el) return;
  const max = el.scrollWidth - el.clientWidth;
  canScroll.value = max > 1;
  atStart.value = el.scrollLeft <= 1;
  atEnd.value = el.scrollLeft >= max - 1;
};

const scrollCards = (direction) => {
  const el = track.value;
  el.scrollBy({ left: direction * el.clientWidth * 0.8, behavior: "smooth" });
};

let resizeObserver;
onMounted(() => {
  resizeObserver = new ResizeObserver(updateArrows);
  resizeObserver.observe(track.value);
});
onBeforeUnmount(() => resizeObserver?.disconnect());

// The background refresh in homeShows() can change the number of cards
// without resizing the track itself.
watch(shows, updateArrows, { flush: "post" });
</script>

<style scoped>
.upcoming {
  --poster-height: 38vh;
  padding: 32px 0 40px;
}

.upcoming-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  min-height: 42px;
  padding: 0 max(20px, 4vw);
  margin-bottom: 16px;
}

.upcoming-title {
  margin: 0;
  color: var(--q-secondary);
  font-family: "Montserrat", sans-serif;
  font-size: 1.75rem;
  font-weight: 600;
  line-height: 1.2;
}

.upcoming-arrows {
  display: flex;
  gap: 8px;
}

.upcoming-track {
  display: flex;
  gap: 24px;
  overflow-x: auto;
  scroll-snap-type: x proximity;
  scroll-padding: 0 max(20px, 4vw);
  padding: 4px max(20px, 4vw) 12px;
}

.upcoming-card {
  flex: 1 0 260px;
  max-width: 420px;
  display: flex;
  flex-direction: column;
  scroll-snap-align: start;
}

.upcoming-label {
  padding: 8px 12px;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

.upcoming-poster {
  display: flex;
  align-items: center;
  justify-content: center;
  height: calc(var(--poster-height) + 24px);
  margin-bottom: 12px;
  background: #efeffb;
}

.upcoming-name {
  color: var(--q-secondary);
  font-size: 1.2rem;
  font-weight: 700;
  line-height: 1.3;
}

.upcoming-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: auto;
  padding-top: 12px;
}

/* Phones: one show at a time, changed only by the arrows (overflow hidden
   blocks swiping and the scrollbar, but scrollBy() still works). The gap matches the track's side padding so
   the neighboring card stays fully off screen. */
@media (max-width: 767px) {
  .upcoming {
    --poster-height: 60vh;
  }

  .upcoming-track {
    gap: max(20px, 4vw);
    overflow-x: hidden;
    scroll-snap-type: x mandatory;
  }

  .upcoming-card {
    flex: 0 0 100%;
    max-width: none;
    scroll-snap-stop: always;
  }
}
</style>
