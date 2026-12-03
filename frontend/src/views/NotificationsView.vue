<script setup>
import { onMounted, onBeforeUnmount } from 'vue'
import { useRouter } from 'vue-router'
import { useNotif } from '../stores/notif'
import { errorMessage } from '../api/client'
import { agoLabel, fmtDate } from '../utils/time'
import Icon from '../components/Icon.vue'

const router = useRouter(), notif = useNotif()
let timer
const ICON = { pin_reset: 'lock', account_deactivated: 'alert' }
const tone = (t) => (t === 'account_deactivated' ? 'bad' : t === 'pin_reset' ? 'warn' : '')
const when = (iso) => { const ms = new Date(iso).getTime(); return Date.now() - ms < 86400000 ? agoLabel(ms) : fmtDate(iso) }
onMounted(() => { notif.load(); timer = setInterval(() => document.visibilityState === 'visible' && notif.load(), 30000) })
onBeforeUnmount(() => clearInterval(timer))
</script>

<template>
  <div class="topbar">
    <button class="iconbtn" aria-label="Kembali" @click="router.back()"><Icon name="back" /></button>
    <div class="tt"><small>Kotak masuk</small><strong>Notifikasi</strong></div>
    <button v-if="notif.unread" class="btn sm ghost markall" @click="notif.readAll">Tandai dibaca</button>
  </div>
  <div class="page">
    <p v-if="notif.error && !notif.items.length" class="err">{{ errorMessage(notif.error) }}</p>
    <template v-if="notif.loading && !notif.items.length"><div class="skel" style="margin:0 0 12px;height:84px" /><div class="skel" style="margin:0 0 12px;height:84px" /></template>
    <div v-if="!notif.loading && !notif.items.length && !notif.error" class="empty">
      <div class="ic"><Icon name="bell" :size="34" /></div>
      <strong style="color:var(--navy)">Belum ada notifikasi</strong>
      <p class="muted">Pemberitahuan dari admin akan muncul di sini.</p>
    </div>
    <article v-for="(n, i) in notif.items" :key="n.id" class="ncard" :class="[tone(n.type), { unread: !n.read_at }]" :style="{ '--i': Math.min(i, 8) }" role="button" tabindex="0"
      @click="notif.read(n)" @keydown.enter="notif.read(n)">
      <span class="nic"><Icon :name="ICON[n.type] || 'bell'" :size="20" /></span>
      <div class="nbody">
        <div class="row"><b>{{ n.title }}</b><i v-if="!n.read_at" class="udot" aria-label="Belum dibaca" /></div>
        <p>{{ n.body }}</p>
        <small>{{ when(n.created_at) }}</small>
      </div>
    </article>
  </div>
</template>
