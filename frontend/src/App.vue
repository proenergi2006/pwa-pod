<script setup>
import { ref, computed, watch } from 'vue'
import { useRoute } from 'vue-router'
import SosButton from './components/SosButton.vue'
import StatusBanners from './components/StatusBanners.vue'
import Icon from './components/Icon.vue'
import DriveAlert from './components/DriveAlert.vue'
import { useDriveGuard } from './composables/useDriveGuard'
import { initTracker } from './stores/tracker'

const route = useRoute()
const showShell = computed(() => !route.meta.public)
// Indikator tab geser mengikuti halaman; detail shipment tetap di tab terakhir (Beranda/Riwayat).
const TAB = { home: 0, history: 1, profile: 2 }
const idx = ref(0)
watch(() => route.name, (n) => { if (n in TAB) idx.value = TAB[n] }, { immediate: true })
watch(showShell, (v) => document.body.classList.toggle('on-login', !v), { immediate: true })
const guard = useDriveGuard()
watch(showShell, (v) => { if (v) { guard.start(); initTracker() } else guard.stop() }, { immediate: true })
</script>

<template>
  <StatusBanners v-if="showShell" />

  <router-view v-slot="{ Component, route: r }">
    <transition name="page" mode="out-in">
      <div :key="r.fullPath" class="view"><component :is="Component" /></div>
    </transition>
  </router-view>

  <template v-if="showShell">
    <SosButton />
    <DriveAlert />
    <nav class="nav" aria-label="Navigasi utama" :style="{ '--i': idx, '--n': 3 }">
      <span class="pill-ind" aria-hidden="true" />
      <router-link to="/" :class="{ on: idx === 0 }"><Icon name="home" />Beranda</router-link>
      <router-link to="/history" :class="{ on: idx === 1 }"><Icon name="history" />Riwayat</router-link>
      <router-link to="/profile" :class="{ on: idx === 2 }"><Icon name="user" />Profil</router-link>
    </nav>
  </template>
</template>
