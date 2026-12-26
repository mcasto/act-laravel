import callApi from "src/assets/call-api";
import getCurrentShow from "src/assets/get-current-show";
import { useStore } from "src/stores/store";

const routes = [
  {
    path: "/",
    component: () => import("layouts/MainLayout.vue"),
    // Deliberately no beforeEnter here — this is the parent of every public
    // route, so anything awaited here blocks first paint of the whole site,
    // not just whichever page is being loaded. Each child route below fetches
    // only the data it actually needs.
    //
    // A few routes below (audition, classes, flex-purchase) have a `global`
    // nav item whose `display` getter depends on data — store.audition,
    // store.courses, store.flex — that's normally only fetched by that same
    // route's own beforeEnter. Left at that, the nav/homepage item (read by
    // NavPartial.vue/GlobalItems.vue) would only ever appear *after* you'd
    // already visited the page it links to. So MainLayout.vue's onMounted()
    // also fetches all three globally, non-blocking, on every page — the
    // route's own beforeEnter fetch still runs too, for the page's own
    // content. Any new global+display route needs the same double-fetch.
    children: [
      {
        name: "home",
        path: "",
        component: () => import("pages/IndexPage.vue"),
        beforeEnter: async () => {
          const store = useStore();
          // Neither fetch may reject here — a rejected beforeEnter aborts the
          // navigation and leaves a blank page (e.g. a 502 from the dev
          // proxy). announcementBanner() swallows its own errors; homeShows()
          // still throws for the other routes that need it, so it's caught
          // here, and IndexPage falls back to the placeholder image.
          await Promise.all([
            store.announcementBanner(),
            store.homeShows().catch((error) => {
              console.warn("Home shows could not be loaded.", error);
            }),
          ]);
        },
        meta: { nav: true, label: "Home" },
      },
      {
        name: "season",
        path: "season",
        component: () => import("pages/SeasonPage.vue"),
        beforeEnter: async (to, from) => {
          const store = useStore();
          await store.seasonShows();
        },
        meta: { nav: true, label: "Season" },
      },
      {
        // A show's saved audition, by its preview link (the uid comes from
        // "Copy preview link" in the admin), shown regardless of its display
        // dates. Not in the nav; the page loads its own data so
        // store.audition (which drives the nav item) is left alone.
        name: "audition-preview",
        path: "audition/preview/:uid",
        component: () => import("pages/AuditionPage.vue"),
        props: (route) => ({ preview: true, uid: route.params.uid }),
        meta: { nav: false },
      },
      {
        name: "audition",
        path: "audition",
        component: () => import("pages/AuditionPage.vue"),
        beforeEnter: async () => {
          const store = useStore();
          await store.currentAudition();
        },
        meta: {
          nav: false,
          global: true,
          sortOrder: 1,
          slug: "audition",
          conditional: "audition",
          label: "Audition",
          get display() {
            const store = useStore();
            if (!store.audition) {
              return false;
            }

            return Object.keys(store.audition).length > 0;
          },
        },
      },
      {
        name: "classes",
        path: "classes",
        component: () => import("pages/CoursesPage.vue"),
        beforeEnter: async (to, from, next) => {
          const store = useStore();
          await store.openCourses();

          if (store.courses.length === 1) {
            const route = `/class-details/${store.courses[0].slug}`;
            next(route);
            return;
          }
          next();
        },
        meta: {
          nav: false,
          global: true,
          sortOrder: 1,
          slug: "classes",
          conditional: "courses",
          label: "Classes",
          get display() {
            const store = useStore();
            return store.courses.length > 0;
          },
        },
      },
      {
        // Same page as /classes, but shows the next upcoming class even
        // before its enrollment window opens — reachable only by direct
        // URL (no nav entry), for sharing/QA ahead of an official announce.
        name: "classes-preview",
        path: "classes/preview",
        component: () => import("pages/CoursesPage.vue"),
        beforeEnter: async (to, from, next) => {
          const store = useStore();
          await store.previewCourses();

          if (store.previewCourses.length === 1) {
            next(`/class-details/${store.previewCourses[0].slug}`);
            return;
          }
          next();
        },
        meta: { nav: false, label: "Classes Preview" },
      },
      {
        name: "volunteer",
        path: "volunteer",
        component: () => import("pages/VolunteerPage.vue"),
        meta: {
          nav: false,
          global: true,
          sortOrder: 1,
          slug: "volunteer",
          label: "Volunteer",
        },
        beforeEnter: async (to, from) => {
          const store = useStore();
          await store.getSkills();
        },
      },
      {
        name: "find-us",
        path: "find-us",
        component: () => import("pages/SnippetPage.vue"),
        beforeEnter: async (to, from) => {
          const store = useStore();
          await store.getSnippet(to.meta.slug);
        },
        meta: {
          nav: false,
          global: true,
          sortOrder: 1,
          slug: "find-us",
          label: "Find Us",
        },
      },
      {
        name: "join-mailing-list",
        path: "join-mailing-list",
        component: () => import("pages/JoinMailingList.vue"),
        meta: {
          nav: false,
          global: true,
          sortOrder: 1,
          label: "Join Mailing List",
        },
      },
      {
        name: "about-us",
        path: "about-us",
        component: () => import("pages/SnippetPage.vue"),
        beforeEnter: async (to, from) => {
          const store = useStore();
          await store.getSnippet(to.meta.slug);
        },
        meta: { nav: true, slug: "about-us", label: "About us" },
      },
      {
        name: "support-us",
        path: "support-us",
        component: () => import("pages/SupportUs.vue"),
        beforeEnter: async () => {
          const store = useStore();
          store.supportUsConfig = await callApi({
            path: "/support-us",
            method: "get",
          });
        },
        meta: { nav: true, label: "Support Us" },
      },
      {
        name: "be-an-angel",
        path: "angel",
        component: () => import("pages/AngelPage.vue"),
        beforeEnter: async (to, from) => {
          const store = useStore();
          const angelsData = await callApi({ path: "/angels", method: "get" });
          store.ourAngels = angelsData;
          store.angelConfig = angelsData;
        },
        meta: {
          nav: true,
          global: true,
          sortOrder: 1,
          slug: "donate",
          label: "Be An Angel",
        },
      },
      {
        name: "news",
        path: "news",
        meta: { nav: true, external: true, label: "News", fbIcon: true },
        beforeEnter: (to, from) => {
          window.open("https://www.facebook.com/cuencacommunitytheater");
          return false;
        },
      },
      {
        name: "contact-us",
        path: "contact",
        component: () => import("pages/ContactPage.vue"),
        meta: { nav: true, label: "Contact Us" },
      },
      {
        name: "gallery",
        path: "gallery",
        component: () => import("pages/GalleryPage.vue"),
        meta: { nav: true, label: "Gallery" },
        beforeEnter: async (to, from) => {
          const store = useStore();
          await store.getGallery();
        },
      },

      {
        // Show details now render as a dialog (ShowDetailsDialog.vue,
        // mounted globally in MainLayout.vue) instead of a dedicated page
        // — a direct/shared link still works, it just opens the dialog and
        // lands on the home page underneath it instead of a standalone
        // route.
        name: "flex-show-details",
        path: "show-details/flex/:uid",
        component: () => import("pages/IndexPage.vue"),
        beforeEnter: async (to) => {
          const store = useStore();
          await store.openFlexShowDetails(to.params.uid);
          return { name: "home" };
        },
        meta: { nav: false, label: "Show Details" },
      },
      {
        name: "show-details",
        path: "show-details/:slug",
        component: () => import("pages/IndexPage.vue"),
        beforeEnter: async (to) => {
          const store = useStore();
          const opened = await store.openShowDetails(to.params.slug);
          return opened ? { name: "home" } : { path: "/not-found" };
        },
        meta: { nav: false, label: "Show Details" },
      },
      {
        name: "purchase-tickets",
        path: "purchase-tickets",
        component: () => import("pages/PurchaseTickets.vue"),
        beforeEnter: async (to, from) => {
          const store = useStore();
          await store.homeShows();
        },
        meta: { nav: false, label: "Purchase Tickets" },
      },
      {
        name: "ticket-confirmation",
        path: "ticket-confirmation/:uuid",
        component: () => import("pages/TicketConfirmation.vue"),
        meta: { nav: false, label: "Ticket Confirmation" },
      },
      {
        name: "flex-redemption-confirm",
        path: "flex-confirm/:token",
        component: () => import("pages/FlexRedemptionConfirm.vue"),
        meta: { nav: false, label: "Confirm Flex Tickets" },
      },
      {
        name: "comp-ticket-confirm",
        path: "comp/:uuid",
        component: () => import("pages/CompTicketConfirm.vue"),
        beforeEnter: async (to) => {
          const store = useStore();

          const comp = await callApi({
            path: `/comp/redeem/${to.params.uuid}`,
            method: "get",
          });

          store.admin.compConfirm = comp;
        },
        meta: { nav: false, label: "Comp Ticket Confirmation" },
      },
      {
        name: "class-details",
        path: "class-details/:slug",
        component: () => import("pages/CourseInfo.vue"),
        beforeEnter: async (to) => {
          const store = useStore();
          const found = await store.classDetails(to.params.slug);
          if (!found) return { path: "/not-found" };
        },
        meta: { nav: false, label: "Class Details" },
      },
      {
        name: "project-charter",
        path: "project-charter",
        component: () => import("pages/ProjectCharterPage.vue"),
        meta: { nav: false, label: "Project Charter" },
      },
      {
        name: "flex-purchase",
        path: "flex-purchase",
        component: () => import("pages/FlexPurchase.vue"),
        beforeEnter: async () => {
          const store = useStore();
          await store.flexshowPurchaseConfig();
        },
        meta: {
          nav: false,
          global: true,
          sortOrder: 1,
          label: "Flex Purchase",
          get display() {
            const store = useStore();
            if (!store.flex?.start_date || !store.flex?.end_date) return false;
            const now = new Date();
            return (
              now >= new Date(store.flex.start_date) &&
              now <= new Date(store.flex.end_date)
            );
          },
        },
      },
      {
        name: "login",
        path: "sign-in",
        component: () => import("pages/SignIn.vue"),
        meta: { label: "Login" },
      },

      /**
       * Admin Routes
       */
      {
        name: "admin",
        path: "admin",
        component: () => import("src/pages/AdminPage.vue"),
        meta: { requireAuth: true, admin: true, nav: false, label: "Admin" },
        children: [
          {
            name: "admin-dashboard",
            path: "dashboard",
            alias: "",
            component: () => import("src/pages/AdminDashboard.vue"),
            meta: {
              requireAuth: true,
              admin: true,
              nav: true,
              order: 10,
              label: "Dashboard",
            },
          },
          {
            name: "admin-shows",
            path: "shows",
            component: () => import("src/pages/AdminShows.vue"),
            beforeEnter: (to, from) => {
              const store = useStore();
              store.getAllShows();
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: true,
              dash: true,
              order: 15,
              label: "Shows",
            },
          },
          {
            // Auditions never apply to a show once it's run its course, so
            // this never shows a show picker — it jumps straight to
            // whichever show is currently running or up next (same
            // "Current Show" definition AdminShows.vue uses). Falls back to
            // rendering AdminAuditions.vue's own "no upcoming show" message
            // only in the rare case nothing qualifies.
            name: "admin-auditions",
            path: "auditions",
            component: () => import("src/pages/AdminAuditions.vue"),
            beforeEnter: async (to, from, next) => {
              const store = useStore();
              await store.getAllShows();

              const show = getCurrentShow(store.admin.shows);
              if (show) {
                next(`/admin/auditions/${show.id}`);
                return;
              }
              next();
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: true,
              dash: true,
              order: 16,
              label: "Auditions",
            },
          },
          {
            name: "admin-auditions-show",
            path: "auditions/:id",
            component: () => import("src/pages/AdminAuditionConfig.vue"),
            beforeEnter: async (to) => {
              const store = useStore();
              await store.editShow(to.params.id);
              await store.getAuditionConfig();
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: false,
              label: "Audition Config",
              section: "auditions",
            },
          },
          {
            // Same "jump straight to the current/upcoming show" behavior as
            // admin-auditions above — volunteer needs are never relevant to
            // a show that's already run.
            name: "admin-volunteer-needs",
            path: "volunteer-needs",
            component: () => import("src/pages/AdminVolunteerNeeds.vue"),
            beforeEnter: async (to, from, next) => {
              const store = useStore();
              await store.getAllShows();

              const show = getCurrentShow(store.admin.shows);
              if (show) {
                next(`/admin/volunteer-needs/${show.id}`);
                return;
              }
              next();
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: true,
              dash: true,
              order: 17,
              label: "Volunteer Needs",
            },
          },
          {
            name: "admin-volunteer-needs-show",
            path: "volunteer-needs/:id",
            component: () => import("src/pages/AdminVolunteerNeedsShow.vue"),
            beforeEnter: async (to) => {
              const store = useStore();
              await store.editShow(to.params.id);
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: false,
              label: "Volunteer Needs",
              section: "volunteer-needs",
            },
          },
          {
            name: "admin-ticket-sales",
            path: "ticket-sales",
            component: () => import("src/pages/AdminTicketSales.vue"),
            beforeEnter: async () => {
              const store = useStore();
              store.admin.ticket_sales = await callApi({
                path: "/ticket-sales",
                method: "get",
                useAuth: true,
              });
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: true,
              dash: true,
              order: 18,
              label: "Ticket Sales",
            },
          },
          {
            name: "admin-payment-methods",
            path: "payment-methods",
            component: () => import("src/pages/AdminPaymentMethods.vue"),
            beforeEnter: async () => {
              const store = useStore();
              store.admin.payment_methods = await callApi({
                path: "/payment-methods",
                method: "get",
                useAuth: true,
              });
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: true,
              dash: true,
              order: 19,
              label: "Payment Methods",
            },
          },
          {
            name: "admin-box-office-checklist",
            path: "box-office-checklist",
            component: () => import("src/pages/AdminBoxOfficeChecklist.vue"),
            meta: {
              requireAuth: true,
              admin: true,
              nav: true,
              dash: true,
              order: 18.7,
              label: "Box Office Checklist",
            },
          },
          {
            name: "admin-email-templates",
            path: "email-templates",
            component: () => import("src/pages/AdminEmailTemplates.vue"),
            meta: {
              requireAuth: true,
              admin: true,
              nav: true,
              dash: true,
              order: 19.5,
              label: "Email Templates",
            },
          },
          {
            name: "admin-ticket-sale-new",
            path: "ticket-sale-new/:show_id",
            component: () => import("src/pages/AdminTicketSaleForm.vue"),
            beforeEnter: async (to) => {
              const store = useStore();
              [store.paymentMethods, store.admin.show] = await Promise.all([
                callApi({
                  path: "/payment-methods",
                  method: "get",
                  useAuth: true,
                }),
                callApi({
                  path: `/shows/${to.params.show_id}`,
                  method: "get",
                  useAuth: true,
                }),
              ]);
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: false,
              dash: false,
              order: 18.5,
              label: "New Ticket Sale",
              section: "ticket-sales",
            },
          },
          {
            name: "admin-ticket-sale-edit",
            path: "admin-ticket-sale-edit/:id",
            component: () => import("src/pages/AdminTicketSaleForm.vue"),
            meta: {
              requireAuth: true,
              admin: true,
              nav: false,
              dash: false,
              order: 18.6,
              label: "Edit Ticket Sale",
              section: "ticket-sales",
            },
          },
          {
            name: "admin-our-angels",
            path: "our-angels",
            component: () => import("src/pages/AdminOurAngels.vue"),
            beforeEnter: (to, from) => {
              // const store = useStore();
              // store.getAllShows();
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: true,
              dash: true,
              order: 55,
              label: "Our Angels",
            },
          },
          {
            name: "admin-announcement-banner",
            path: "announcement-banner",

            component: () => import("src/pages/AdminAnnouncementBanner.vue"),
            beforeEnter: async () => {
              const store = useStore();
              // Awaited so the editor opens on the current server copy, not
              // whatever happened to be persisted in this browser.
              await store.announcementBanner();
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: true,
              dash: true,
              order: 20,
              label: "Announcement Banner",
            },
          },
          {
            name: "admin-flex-purchase-config",
            path: "flex-purchase-config",
            component: () => import("src/pages/AdminFlexPurchase.vue"),
            beforeEnter: async () => {
              const store = useStore();
              store.flexshowPurchaseConfig();
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: true,
              dash: true,
              order: 21,
              label: "Flex Purchase Config",
            },
          },
          {
            name: "admin-flex-purchases",
            path: "flex-purchases",
            component: () => import("src/pages/AdminFlexPurchases.vue"),
            beforeEnter: async () => {
              const store = useStore();

              store.admin.flex_purchases = await callApi({
                path: "/admin/flex-purchases",
                method: "get",
                useAuth: true,
              });
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: true,
              dash: true,
              order: 22,
              label: "Flex Purchases",
            },
          },
          {
            name: "admin-flex-usage",
            path: "flex-usage",
            component: () => import("src/pages/AdminFlexUsage.vue"),
            beforeEnter: async () => {
              const store = useStore();

              store.admin.flex_usage = await callApi({
                path: "/admin/flex-usage",
                method: "get",
                useAuth: true,
              });
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: true,
              dash: true,
              order: 22.5,
              label: "Flex Usage",
            },
          },
          {
            name: "admin-classes",
            path: "classes",
            component: () => import("src/pages/AdminClasses.vue"),
            beforeEnter: async () => {
              const store = useStore();

              store.admin.courses = await callApi({
                path: "/admin/courses",
                method: "get",
                useAuth: true,
              });
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: true,
              dash: true,
              order: 25,
              label: "Classes",
            },
          },
          {
            name: "admin-edit-course",
            path: "edit-course/:id",
            component: () => import("src/pages/AdminEditCourse.vue"),
            beforeEnter: async (to) => {
              const store = useStore();

              store.admin.editCourse = await callApi({
                path: `/admin/courses/${to.params.id}`,
                method: "get",
                useAuth: true,
              });
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: false,
              dash: false,
              label: "Edit Course",
              section: "classes",
            },
          },
          {
            name: "admin-site-config",
            path: "site-config",
            component: () => import("src/pages/AdminSiteConfig.vue"),
            beforeEnter: async (to, from) => {
              const store = useStore();
              await store.getSiteConfig();
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: true,
              dash: true,
              order: 30,
              label: "Site Config",
            },
          },
          {
            name: "admin-contacts",
            path: "contacts",
            component: () => import("src/pages/AdminContacts.vue"),
            beforeEnter: async () => {
              const store = useStore();

              store.admin.contacts = await callApi({
                path: "/contacts",
                method: "get",
                useAuth: true,
              });
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: true,
              dash: true,
              order: 50,
              label: "Contacts",
            },
          },
          {
            name: "admin-quick-messages",
            path: "quick-messages",
            component: () => import("src/pages/AdminMessageUs.vue"),
            beforeEnter: async () => {
              const store = useStore();

              store.admin.message_us_submissions = await callApi({
                path: "/message-us",
                method: "get",
                useAuth: true,
              });
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: true,
              dash: true,
              order: 51,
              label: "Quick Messages",
            },
          },
          {
            name: "admin-users",
            path: "users",
            component: () => import("src/pages/AdminUsers.vue"),
            meta: {
              requireAuth: true,
              admin: true,
              nav: true,
              dash: true,
              order: 60,
              label: "Users",
            },
            beforeEnter: async (to, from) => {
              const store = useStore();
              await store.getUsers();
            },
          },
          {
            name: "admin-change-log",
            path: "changelog",
            component: () => import("src/pages/AdminChangeLog.vue"),
            beforeEnter: async () => {
              const store = useStore();
              store.admin.change_logs = await callApi({
                path: "/change-logs",
                method: "get",
                useAuth: true,
              });
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: true,
              dash: true,
              order: 100,
              label: "Changelog",
            },
          },
          {
            name: "admin-mail-log",
            path: "mail-log",
            component: () => import("src/pages/AdminMailLog.vue"),
            beforeEnter: async () => {
              const store = useStore();
              store.admin.mail_logs = await callApi({
                path: "/mail-logs",
                method: "get",
                useAuth: true,
              });
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: true,
              dash: true,
              order: 101,
              label: "Mail Log",
            },
          },
          {
            name: "admin-sold-out-notifications",
            path: "sold-out-notifications",
            component: () => import("src/pages/AdminSoldOutNotifications.vue"),
            beforeEnter: async () => {
              const store = useStore();
              store.admin.sold_out_notification_recipients = await callApi({
                path: "/sold-out-notification-recipients",
                method: "get",
                useAuth: true,
              });
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: true,
              dash: true,
              order: 26,
              label: "Sold Out Notifications",
            },
          },
          {
            name: "admin-edit-show",
            path: "edit-show/:id",
            component: () => import("src/pages/AdminEditShow.vue"),
            beforeEnter: async (to) => {
              const store = useStore();
              await store.editShow(to.params.id);
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: false,
              label: "Edit Show",
              section: "shows",
            },
          },
          {
            name: "admin-comp-config",
            path: "comp-config",
            component: () => import("src/pages/AdminCompConfig.vue"),
            beforeEnter: async () => {
              const store = useStore();

              store.admin.compList = await callApi({
                path: `/comp/${store.admin.show.id}`,
                method: "get",
                useAuth: true,
              });
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: false,
              label: "Comp Config",
              section: "shows",
            },
          },
          {
            name: "admin-show-gallery",
            path: "gallery",
            component: () => import("src/pages/AdminGallery.vue"),
            meta: {
              requireAuth: true,
              admin: true,
              nav: false,
              label: "Show Gallery",
              section: "shows",
            },
          },

          {
            name: "admin-new-show",
            path: "new-show",
            component: () => import("src/pages/AdminEditShow.vue"),
            beforeEnter: async () => {
              const store = useStore();
              await store.newShow();
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: false,
              label: "New Show",
              section: "shows",
            },
          },
          // {
          //   name: "Tickets",
          //   path: "tickets",
          //   component: () => import("src/pages/AdminTickets.vue"),
          //   meta: { requireAuth: true, admin: true, nav: true, dash:true },
          // },
          {
            name: "admin-patrons",
            path: "patrons",
            component: () => import("src/pages/AdminPatrons.vue"),
            beforeEnter: async () => {
              const store = useStore();

              store.admin.patrons = await callApi({
                path: "/admin/patrons",
                method: "get",
                useAuth: true,
              });
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: true,
              dash: true,
              order: 23,
              label: "Patrons",
            },
          },
          {
            name: "admin-project-charters",
            path: "project-charters",
            component: () => import("src/pages/AdminProjectCharters.vue"),
            beforeEnter: async () => {
              const store = useStore();

              store.admin.project_charters = await callApi({
                path: "/admin/project-charters",
                method: "get",
                useAuth: true,
              });
            },
            meta: {
              requireAuth: true,
              admin: true,
              nav: true,
              dash: true,
              order: 24,
              label: "Project Charters",
            },
          },
          // {
          //   name: "Donations",
          //   path: "donations",
          //   component: () => import("src/pages/AdminDonations.vue"),
          //   meta: { requireAuth: true, admin: true, nav: true, dash:true },
          // },
          // {
          //   name: "Payments",
          //   path: "payments",
          //   component: () => import("src/pages/AdminPayments.vue"),
          //   meta: { requireAuth: true, admin: true, nav: true, dash:true },
          // },
        ],
      },
    ],
  },

  /**
   * Director page — show-scoped access for a production team (director,
   * AD, stage manager…), installable as a PWA scoped to /director (see
   * DirectorLayout.vue, public/director-manifest.json, public/director-sw.js).
   * Uses its own 'director' token (src/director/api.js), never the admin
   * login, and has no links out to the rest of the site.
   */
  {
    path: "/director",
    component: () => import("layouts/DirectorLayout.vue"),
    meta: { nav: false },
    children: [
      {
        name: "director-home",
        path: "",
        component: () => import("pages/director/DirectorHome.vue"),
        meta: { nav: false },
      },
      {
        name: "director-setup",
        path: "setup",
        component: () => import("pages/director/DirectorSetup.vue"),
        meta: { nav: false },
      },
      {
        // The link an admin emails from Production Team Access.
        name: "director-open",
        path: "open/:token",
        component: () => import("pages/director/DirectorOpen.vue"),
        meta: { nav: false },
      },
      {
        // The sign-in email's "Sign me in" button (DirectorLogin.vue).
        name: "director-login",
        path: "login/:token",
        component: () => import("pages/director/DirectorLogin.vue"),
        meta: { nav: false },
      },
      {
        name: "director-show",
        path: "show/:id(\\d+)",
        component: () => import("pages/director/DirectorShow.vue"),
        meta: { nav: false },
      },
      {
        path: ":rest(.*)*",
        redirect: { name: "director-home" },
      },
    ],
  },

  // Always leave this as last one,
  // but you can also remove it
  {
    path: "/:catchAll(.*)*",
    component: () => import("pages/ErrorNotFound.vue"),
    meta: { nav: false },
  },
];

export default routes;
