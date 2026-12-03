import { createRouter, createWebHistory } from 'vue-router'
import { tokenStore } from '../api/client'

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/login', name: 'login', component: () => import('../views/LoginView.vue'), meta: { public: true } },
    { path: '/', name: 'home', component: () => import('../views/HomeView.vue') },
    { path: '/history', name: 'history', component: () => import('../views/HistoryView.vue') },
    { path: '/shipments/:id', name: 'shipment', component: () => import('../views/ShipmentView.vue'), props: true },
    { path: '/score', name: 'score', component: () => import('../views/ScoreView.vue') },
    { path: '/notifications', name: 'notifications', component: () => import('../views/NotificationsView.vue') },
    { path: '/profile', name: 'profile', component: () => import('../views/ProfileView.vue') },
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
})

router.beforeEach((to) => {
  if (!to.meta.public && !tokenStore.get()) return { name: 'login' }
  if (to.name === 'login' && tokenStore.get()) return { name: 'home' }
})

export default router
