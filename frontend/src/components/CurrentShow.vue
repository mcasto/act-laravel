<template>
  <section v-if="show" class="current-show hero-band text-white">
    <div class="show-heading">
      <div class="show-status">
        {{ show.active ? "Currently Playing!" : "Up Next" }}
      </div>
      <h1 class="show-title">{{ show.name }}</h1>
      <div v-if="show.tagline" class="show-tagline">{{ show.tagline }}</div>
    </div>

    <div v-if="show.poster" class="show-poster">
      <poster-with-banner
        :src="POSTER_BASE_URL + show.poster"
        :alt="`${show.name} poster`"
        max-height="60vh"
        :sold-out="allSoldOut"
        class="shadow-10"
      />
    </div>

    <div class="show-body">
      <div v-if="performanceDates" class="show-dates">
        {{ performanceDates }}
      </div>

      <div class="show-credits">
        <div v-if="show.writer">
          <span class="text-bold">Written By:</span> {{ show.writer }}
        </div>
        <div>
          <span class="text-bold">Directed By:</span>
          {{ show.director || "TBA" }}
        </div>
      </div>

      <div v-if="show.info" class="show-info" v-html="show.info"></div>

      <div v-if="ticketsStart && !show.tentative" class="show-on-sale">
        <span class="text-bold">Tickets On Sale:</span> {{ ticketsStart }}
      </div>

      <div class="show-actions">
        <q-btn
          v-if="!ticketsStart && !show.tentative && !allSoldOut"
          label="Purchase Tickets"
          color="accent"
          text-color="dark"
          size="lg"
          unelevated
          :icon="fasTicket"
          to="/purchase-tickets"
        />
        <q-btn
          v-if="show.audition"
          label="Audition For This Show"
          color="white"
          outline
          size="lg"
          to="/audition"
        />
        <q-btn
          label="Details"
          color="white"
          outline
          size="lg"
          :icon="matInfo"
          @click="store.openShowDetails(show.slug)"
        />
      </div>
    </div>
  </section>
</template>

<script setup>
import { fasTicket } from "@quasar/extras/fontawesome-v6";
import { matInfo } from "@quasar/extras/material-icons";
import { POSTER_BASE_URL } from "src/assets/constants";
import { format, formatISO, isFuture, parseISO } from "date-fns";
import formatPerformanceDateRange from "src/assets/format-performance-date-range";
import { useStore } from "src/stores/store";
import { computed } from "vue";
import PosterWithBanner from "src/components/PosterWithBanner.vue";

const store = useStore();

// saves some typing
const show = computed(() => {
  if (!store.home.currentShow) return null;

  const active = store.home.currentShow.performances.find(
    ({ date }) => date == formatISO(new Date(), { representation: "date" }),
  );

  return { ...store.home.currentShow, active };
});

const performanceDates = computed(() => {
  if (!show.value) return false;

  const dates = show.value.performances
    .map(({ date }) => parseISO(date))
    .sort((a, b) => a - b);

  if (dates.length === 0) return false;

  if (show.value.tentative) {
    return format(dates[0], "MMM y");
  }

  return formatPerformanceDateRange(dates);
});

const allSoldOut = computed(() => {
  const perfs = show.value?.performances ?? [];
  return perfs.length > 0 && perfs.every((p) => p.sold_out);
});

const ticketsStart = computed(() => {
  if (!show.value) {
    return false;
  }

  // if ticket sales have started, no need to display ticket start
  if (!isFuture(parseISO(show.value.ticket_sales_start))) {
    return false;
  }

  return format(parseISO(show.value.ticket_sales_start), "PP");
});
</script>

<style scoped>
/* Phones: title, poster, then the text and buttons, in one column. */
.current-show {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 20px;
  padding: 28px 20px 36px;
}

.show-poster {
  text-align: center;
}

.show-status {
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  margin-bottom: 8px;
}

/* Overrides the global h1 rule in app.scss (centered, dark indigo). */
.show-title {
  margin: 0;
  color: inherit;
  text-align: left;
  font-family: "Montserrat", sans-serif;
  font-size: clamp(2.25rem, 4.5vw, 5rem);
  font-weight: 600;
  line-height: 1.05;
  letter-spacing: -0.01em;
  text-wrap: balance;
  overflow-wrap: break-word;
}

.show-tagline {
  margin-top: 12px;
  font-size: 1.35rem;
  font-style: italic;
}

.show-dates {
  font-size: 1.35rem;
  font-weight: 700;
}

.show-credits {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 24px;
  margin-top: 4px;
}

.show-info {
  max-width: 85ch;
  margin-top: 12px;
  font-size: 1rem;
  line-height: 1.5;
}

.show-on-sale {
  margin-top: 20px;
  font-size: 1.1rem;
}

.show-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  margin-top: 16px;
}

/* Wider screens: title and text on the left, poster on the right at 40% of
   the page width (PosterWithBanner's max-height caps it at 60vh). */
@media (min-width: 768px) {
  .current-show {
    grid-template-columns: minmax(0, 1fr) 40vw;
    grid-template-rows: auto 1fr;
    column-gap: 32px;
    row-gap: 14px;
    padding: 20px 4vw 40px;
  }

  .show-heading {
    grid-area: 1 / 1;
  }

  .show-body {
    grid-area: 2 / 1;
  }

  .show-poster {
    grid-area: 1 / 2 / span 2;
  }
}
</style>
