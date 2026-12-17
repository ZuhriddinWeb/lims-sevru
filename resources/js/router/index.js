import { createRouter, createWebHistory } from "vue-router";
import { useAuthStore } from "@/stores/auth";
import AppLayout from "@/layouts/AppLayout.vue";
import worksheetRoutes from '@/modules/worksheets/routes' // Ishchi varaqlar (sinov moduli)
import interlabRoutes from '@/modules/interlab/routes'
import intakeRoutes, { installPortalGuard } from '@/modules/intake/routes' // [P15]
import insightsRoutes from '@/modules/insights/routes' // [P16] Rahbariyat paneli 2.0, smenalar
import centralRoutes from '@/modules/central/routes' // [P44] Markaziy portalga uzatish

const routes = [
  {
    path: "/login",
    name: "login",
    component: () => import("@/views/auth/Login.vue"),
    meta: { guest: true },
  },

  // [P50] Kiosk — zavod hududidagi planshet: o'z kirish ekrani (tabel + PIN), menyusiz, to'liq ekran
  {
    path: "/kiosk",
    name: "kiosk",
    component: () => import("@/modules/agents/views/Kiosk.vue"),
  },
  // [P53] Yorliq / shifr varag'ini chop etish — menyusiz alohida oyna
  {
    path: "/print/labels",
    name: "print-labels",
    component: () => import("@/modules/ciphers/views/LabelPrint.vue"),
    meta: { auth: true },
  },

  {
    path: "/",
    component: AppLayout,
    meta: { auth: true },
    children: [
      { path: "", redirect: { name: "dashboard" } },

      {
        path: "dashboard",
        name: "dashboard",
        component: () => import("@/views/dashboard/Dashboard.vue"),
      },

      {
        path: "executive",
        name: "executive",
        component: () => import("@/views/dashboard/Executive.vue"),
        meta: { permission: "executive.view" },
      },

      {
        path: "reports",
        name: "reports",
        component: () => import("@/views/dashboard/Reports.vue"),
        meta: { permission: "executive.view" },
      },

      /* ---- Laboratoriya modullari ---- */
      {
        path: "samples",
        name: "samples",
        component: () => import("@/views/samples/SampleList.vue"),
        meta: { permission: "samples.view" },
      },
      {
        path: "samples/:id",
        name: "sample-detail",
        component: () => import("@/views/samples/SampleDetail.vue"),
        meta: { permission: "samples.view" },
      },
      {
        path: "samples/:id/protocol",
        name: "sample-protocol",
        component: () => import("@/views/samples/SampleProtocol.vue"),
        meta: { permission: "samples.view" },
      },
      {
        path: "test-objects",
        name: "test-objects",
        component: () => import("@/views/testobjects/TestObjectList.vue"),
        meta: { permission: "test_objects.view" },
      },
      {
        path: "test-objects/:id",
        name: "test-object-detail",
        component: () => import("@/views/testobjects/TestObjectDetail.vue"),
        meta: { permission: "test_objects.view" },
      },
      {
        path: "equipment",
        name: "equipment",
        component: () => import("@/views/equipment/EquipmentList.vue"),
        meta: { permission: "equipment.view" },
      },
      {
        path: "equipment/:id",
        name: "equipment-detail",
        component: () => import("@/views/equipment/EquipmentDetail.vue"),
        meta: { permission: "equipment.view" },
      },
      {
        path: "water-orders",
        name: "water-orders",
        component: () => import("@/views/water/WaterOrderList.vue"),
        meta: { permission: "water_orders.view" },
      },
      {
        path: "water-orders/:id",
        name: "water-order-detail",
        component: () => import("@/views/water/WaterOrderDetail.vue"),
        meta: { permission: "water_orders.view" },
      },
      {
        path: "monitoring-points",
        name: "monitoring-points",
        component: () => import("@/views/ResourcePage.vue"),
        meta: {
          permission: "monitoring_points.view",
          resource: "monitoring_points",
        },
      },
      {
        path: "ai-analysis",
        name: "ai-analysis",
        component: () => import("@/views/water/AiAnalysis.vue"),
        meta: { permission: "water_orders.view" },
      },

      /* ---- Kataloglar (universal CRUD) ---- */
      {
        path: "laboratories",
        name: "laboratories",
        component: () => import("@/views/ResourcePage.vue"),
        meta: { permission: "catalog.view", resource: "laboratories" },
      },
      {
        path: "laboratory-groups",
        name: "laboratory-groups",
        component: () => import("@/views/ResourcePage.vue"),
        meta: { permission: "catalog.view", resource: "laboratory_groups" },
      },
      {
        path: "elements",
        name: "elements",
        component: () => import("@/views/ResourcePage.vue"),
        meta: { permission: "catalog.view", resource: "elements" },
      },
      {
        path: "test-profiles",
        name: "test-profiles",
        component: () => import("@/views/ResourcePage.vue"),
        meta: { permission: "catalog.view", resource: "test_profiles" },
      },
      // [P48] Namuna turlari va holatlari
      {
        path: "sample-types",
        name: "sample-types",
        component: () => import("@/views/ResourcePage.vue"),
        meta: { permission: "catalog.view", resource: "sample_types" },
      },
      {
        path: "sample-states",
        name: "sample-states",
        component: () => import("@/views/ResourcePage.vue"),
        meta: { permission: "catalog.view", resource: "sample_states" },
      },
      // [P49] Qabul nuqtalari
      {
        path: "receive-points",
        name: "receive-points",
        component: () => import("@/views/ResourcePage.vue"),
        meta: { permission: "catalog.view", resource: "receive_points" },
      },

      /* ---- Administratsiya ---- */
      {
        path: "users",
        name: "users",
        component: () => import("@/views/ResourcePage.vue"),
        meta: { permission: "users.view", resource: "users" },
      },
      {
        path: "roles",
        name: "roles",
        component: () => import("@/views/admin/RoleList.vue"),
        meta: { permission: "roles.view" },
      },
      {
        path: "menu-items",
        name: "menu-items",
        component: () => import("@/views/ResourcePage.vue"),
        meta: { permission: "menu.manage", resource: "menu_items" },
      },
      {
        path: "activity-logs",
        name: "activity-logs",
        component: () => import("@/views/admin/ActivityLog.vue"),
        meta: { permission: "logs.view" },
      },
      {
        path: "/trash",
        name: "trash",
        component: () => import("@/views/admin/Trash.vue"),
        meta: { permission: "trash.view" },
      },
      {
        path: "/manual",
        name: "manual",
        component: () => import("@/views/dashboard/Manual.vue"),
        meta: {
          /* permission yo'q — hammaga ochiq */
        },
      },
      {
        path: "profile",
        name: "profile",
        component: () => import("@/views/admin/Profile.vue"),
      },
      {
        path: "forbidden",
        name: "forbidden",
        component: () => import("@/views/Forbidden.vue"),
      },
       /* ---- Ishchi varaqlar (sinov moduli) — olib tashlash uchun shu qatorni o'chiring ---- */
      ...worksheetRoutes,

      /* ---- Laboratoriyalararo tekshiruv — olib tashlash uchun shu qatorni o'chiring ---- */
      ...interlabRoutes,

      /* ---- [P15] Buyurtmachi bo'limlar, buyurtmachi portali, proba qoldiqlari ---- */
      ...intakeRoutes,

      /* ---- [P16] Rahbariyat paneli 2.0 (eski panel: /executive/classic) va smenalar ---- */
      ...insightsRoutes,
      ...centralRoutes,
      // [P50] Yo'nalishlar va agentlar (laboratoriya va buyurtmachi mas'uli)
      {
        path: "agent-routes",
        name: "agent-routes",
        component: () => import("@/modules/agents/views/AgentRoutes.vue"),
        meta: { permission: ["agent_routes.manage", "portal.routes"] },
      },
      // [P51] Nazorat rejalari va smena navbati
      {
        path: "control-plans",
        name: "control-plans",
        component: () => import("@/modules/control/views/ControlPlans.vue"),
        meta: { permission: "control_plans.manage" },
      },
      // [P53] Shifrlar
      {
        path: "ciphers",
        name: "ciphers",
        component: () => import("@/modules/ciphers/views/Ciphers.vue"),
        meta: { permission: ["ciphers.print", "ciphers.manage"] },
      },
      // [P54] Bo'lim shifrlari: buyurtmachi «Shifrlarim», laboratoriya — istalgan bo'lim
      {
        path: "portal/ciphers",
        name: "portal-ciphers",
        component: () => import("@/modules/ciphers/views/PortalCiphers.vue"),
        meta: { permission: ["portal.ciphers", "kiosk.use", "ciphers.print", "ciphers.manage"] },
      },
      {
        path: "control-board",
        name: "control-board",
        component: () => import("@/modules/control/views/ControlBoard.vue"),
        meta: { permission: ["control_board.view", "control_board.receive"] },
      },
      {
        path: ":pathMatch(.*)*",
        name: "not-found",
        component: () => import("@/views/NotFound.vue"),
      },
    ],
  },
];

export const router = createRouter({
  history: createWebHistory(),
  routes,
  scrollBehavior: (to, from, saved) => saved ?? { top: 0 },
});

router.beforeEach(async (to) => {
  const auth = useAuthStore();

  // Birinchi yuklanishda sessiyani tekshirish
  if (!auth.booted) {
    await auth.fetchUser();
  }

  if (to.meta.auth && !auth.isAuthenticated) {
    return {
      name: "login",
      query: to.fullPath !== "/" ? { redirect: to.fullPath } : {},
    };
  }

  if (to.meta.guest && auth.isAuthenticated) {
    return { name: "dashboard" };
  }
  // Ruxsat tekshiruvi — menyuda ko'rinmasa ham to'g'ridan-to'g'ri URL himoyalangan
  if (
    to.meta.permission &&
    auth.isAuthenticated &&
    !auth.can(to.meta.permission)
  ) {
    return { name: "forbidden" };
  }

  return true;
});
installPortalGuard(router)