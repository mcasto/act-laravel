<template>
  <section class="upcoming">
    <div class="upcoming-header" :class="{ 'upcoming-header--centered': !canScroll }">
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

    <div
      ref="track"
      class="upcoming-track"
      :style="{ '--per-view': perView }"
      @scroll.passive="updateArrows"
    >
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
import {
  computed,
  nextTick,
  onBeforeUnmount,
  onMounted,
  ref,
  watch,
} from "vue";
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

// CARD_GAP also sets the track's CSS gap (v-bind below).
const CARD_MIN_WIDTH = 260;
const CARD_GAP = 24;
const cardGap = `${CARD_GAP}px`;

const track = ref(null);
const perView = ref(1);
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

// Show only as many whole cards as fit; phones always get one.
const updateLayout = async () => {
  const el = track.value;
  if (!el) return;
  const fits = window.matchMedia("(max-width: 767px)").matches
    ? 1
    : Math.floor((el.clientWidth + CARD_GAP) / (CARD_MIN_WIDTH + CARD_GAP));
  perView.value = Math.max(1, Math.min(fits, shows.value.length));
  await nextTick();
  updateArrows();
};

// One full row at a time; the browser stops at the last card.
const scrollCards = (direction) => {
  const el = track.value;
  el.scrollBy({
    left: direction * (el.clientWidth + CARD_GAP),
    behavior: "smooth",
  });
};

let resizeObserver;
onMounted(() => {
  // Browsers pause ResizeObserver in background tabs, so don't wait for it.
  updateLayout();
  resizeObserver = new ResizeObserver(updateLayout);
  resizeObserver.observe(track.value);
});
onBeforeUnmount(() => resizeObserver?.disconnect());

// The background refresh in homeShows() can change the number of cards
// without resizing the track itself.
watch(shows, updateLayout, { flush: "post" });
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

.upcoming-header--centered {
  justify-content: center;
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

/* Moved only by the arrows: hidden overflow means no scrollbar or swiping,
   but scrollBy() still works. Side space is margin, not padding, so
   neighboring cards are clipped instead of peeking in. */
.upcoming-track {
  display: flex;
  gap: v-bind(cardGap);
  margin: 0 max(20px, 4vw);
  overflow-x: hidden;
  scroll-snap-type: x mandatory;
}

.upcoming-card {
  flex: 0 0
    calc((100% - (var(--per-view) - 1) * v-bind(cardGap)) / var(--per-view));
  max-width: 420px;
  display: flex;
  flex-direction: column;
  scroll-snap-align: start;
}

/* Center the row when the cards don't fill it. */
.upcoming-card:first-child {
  margin-left: auto;
}

.upcoming-card:last-child {
  margin-right: auto;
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

/* Phones: one full-width show at a time (see updateLayout). */
@media (max-width: 767px) {
  .upcoming {
    --poster-height: 60vh;
  }

  .upcoming-card {
    max-width: none;
  }
}
</style>
