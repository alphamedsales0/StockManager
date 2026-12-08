<template>
  <v-container fluid class="pa-4 pa-md-6">
    <!-- ── Header ─────────────────────────────────────────── -->
    <div class="d-flex flex-wrap align-center justify-space-between ga-3 mb-6">
      <div>
        <h1 class="text-h5 font-weight-bold">Benachrichtigungen</h1>
        <p class="text-body-2 text-medium-emphasis ma-0">
          <template v-if="unreadCount > 0">
            {{ unreadCount }} ungelesen
          </template>
          <template v-else>Alle gelesen</template>
          · {{ total }} insgesamt
        </p>
      </div>

      <div class="d-flex align-center ga-2">
        <v-btn
          variant="tonal"
          color="primary"
          prepend-icon="mdi-check-all"
          :disabled="unreadCount === 0 || markingAll"
          :loading="markingAll"
          @click="markAllRead"
        >
          Alle als gelesen markieren
        </v-btn>
        <v-btn
          variant="text"
          icon="mdi-refresh"
          :loading="loading"
          @click="loadNotifications"
        />
      </div>
    </div>

    <!-- ── Filtres ─────────────────────────────────────────── -->
    <v-card class="mb-4 pa-3" rounded="lg" variant="flat">
      <div class="d-flex flex-wrap align-center ga-3">
        <v-text-field
          v-model="search"
          density="compact"
          variant="solo-filled"
          rounded="pill"
          placeholder="Suchen…"
          prepend-inner-icon="mdi-magnify"
          hide-details
          clearable
          class="flex-grow-1"
          style="max-width: 360px"
          @keyup.enter="applyFilters"
          @click:clear="applyFilters"
        />

        <v-btn-toggle
          v-model="filter"
          mandatory
          density="comfortable"
          variant="outlined"
          divided
          @update:model-value="applyFilters"
        >
          <v-btn value="all">Alle</v-btn>
          <v-btn value="unread">Ungelesen</v-btn>
        </v-btn-toggle>

        <v-select
          v-model="typeFilter"
          :items="typeOptions"
          item-title="label"
          item-value="value"
          density="compact"
          variant="outlined"
          hide-details
          style="max-width: 200px"
          @update:model-value="applyFilters"
        />
      </div>
    </v-card>

    <!-- ── Liste ──────────────────────────────────────────── -->
    <v-card rounded="lg" variant="flat" class="notif-list-card">
      <v-progress-linear
        v-if="loading"
        indeterminate
        color="primary"
        height="2"
      />

      <div v-if="!loading && notifications.length === 0" class="empty-state">
        <v-icon size="64" color="grey-lighten-1">mdi-bell-off-outline</v-icon>
        <p class="text-subtitle-1 mt-3 mb-1">Keine Benachrichtigungen</p>
        <p class="text-body-2 text-medium-emphasis">
          {{ search || filter === 'unread' ? 'Keine Treffer für die aktuellen Filter.' : 'Du bist auf dem neuesten Stand.' }}
        </p>
      </div>

      <v-list v-else lines="two" class="py-0">
        <template v-for="(n, index) in notifications" :key="n.id">
          <v-list-item
            :class="{ 'unread-item': !n.is_read }"
            class="notif-item"
            @click="openNotification(n)"
          >
            <template #prepend>
              <v-avatar :color="getTypeColor(n.type)" variant="tonal" size="40">
                <v-icon :icon="getTypeIcon(n.type)" />
              </v-avatar>
            </template>

            <v-list-item-title class="d-flex align-center ga-2">
              <span class="text-truncate font-weight-medium">{{ n.title }}</span>
              <v-chip v-if="!n.is_read" color="error" size="x-small" variant="flat">neu</v-chip>
            </v-list-item-title>

            <v-list-item-subtitle class="mt-1">
              <span class="text-body-2 text-medium-emphasis d-block notif-message">
                {{ n.message }}
              </span>
              <span class="text-caption text-grey mt-1 d-inline-block">
                {{ n.formatted_date }}
              </span>
            </v-list-item-subtitle>

            <template #append>
              <div class="d-flex align-center ga-1">
                <v-btn
                  v-if="!n.is_read"
                  icon="mdi-check"
                  size="small"
                  variant="text"
                  title="Als gelesen markieren"
                  @click.stop="markRead(n)"
                />
                <v-btn
                  v-if="n.link"
                  icon="mdi-arrow-right"
                  size="small"
                  variant="text"
                  title="Details"
                  @click.stop="openNotification(n)"
                />
              </div>
            </template>
          </v-list-item>
          <v-divider v-if="index < notifications.length - 1" />
        </template>
      </v-list>

      <!-- ── Pagination ──────────────────────────────────── -->
      <div v-if="total > limit" class="d-flex justify-center pa-3">
        <v-pagination
          v-model="page"
          :length="Math.ceil(total / limit)"
          :total-visible="6"
          density="comfortable"
          @update:model-value="loadNotifications"
        />
      </div>
    </v-card>
  </v-container>
</template>

<script setup>
import { ref, onMounted, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'
import axios from 'axios'
import { useNotificationStore } from '../stores/notifications'

const router = useRouter()
const notificationStore = useNotificationStore()

// ── State ────────────────────────────────────────────────────────
const notifications = ref([])
const unreadCount = ref(0)
const total = ref(0)
const page = ref(1)
const limit = ref(20)
const loading = ref(false)
const markingAll = ref(false)

const search = ref('')
const filter = ref('all') // 'all' | 'unread'
const typeFilter = ref('')

// ── Konstanten ───────────────────────────────────────────────────
const TYPE_ICONS = {
  info: 'mdi-information',
  warning: 'mdi-alert',
  success: 'mdi-check-circle',
  error: 'mdi-close-circle',
}
const TYPE_COLORS = {
  info: 'info',
  warning: 'warning',
  success: 'success',
  error: 'error',
}
const typeOptions = [
  { label: 'Alle Typen', value: '' },
  { label: 'Info', value: 'info' },
  { label: 'Warnung', value: 'warning' },
  { label: 'Erfolg', value: 'success' },
  { label: 'Fehler', value: 'error' },
]

const getTypeIcon = (t) => TYPE_ICONS[t] ?? 'mdi-bell'
const getTypeColor = (t) => TYPE_COLORS[t] ?? 'grey'

// ── Laden ────────────────────────────────────────────────────────
const loadNotifications = async () => {
  loading.value = true
  try {
    // ✅ Envoie TOUS les paramètres attendus par le backend
    const params = {
      page: page.value,
      limit: limit.value, // 20, pas 'all'
    }
    if (filter.value === 'unread') params.filter = 'unread'
    if (typeFilter.value) params.type = typeFilter.value
    if (search.value?.trim()) params.search = search.value.trim()

    const { data } = await axios.get('/api/get_all_notifications.php', {
      params,
      withCredentials: true,
    })

    if (data.success) {
      notifications.value = data.notifications
      unreadCount.value = data.unreadCount
      total.value = data.total
    } else {
      notificationStore.showError(
        'Fehler',
        data.message || 'Laden fehlgeschlagen',
      )
    }
  } catch (err) {
    console.error('[loadNotifications] error:', err)
    if (err.response?.status === 401) {
      router.push('/login')
    } else {
      notificationStore.showError(
        'Netzwerkfehler',
        'Benachrichtigungen konnten nicht geladen werden.',
      )
    }
  } finally {
    loading.value = false
  }
}

// ── Als gelesen markieren (einzeln) ──────────────────────────────
const markRead = async (n) => {
  if (n.is_read) return
  // Optimistic update
  n.is_read = 1
  unreadCount.value = Math.max(0, unreadCount.value - 1)

  try {
    await axios.post(
      '/api/mark_read.php',
      { type: 'notification', id: n.id },
      { withCredentials: true },
    )
  } catch {
    // Rollback
    n.is_read = 0
    unreadCount.value++
  }
}

// ── Alle als gelesen ─────────────────────────────────────────────
const markAllRead = async () => {
  if (unreadCount.value === 0) return
  markingAll.value = true

  const ids = notifications.value.filter((n) => !n.is_read).map((n) => n.id)
  const prevUnread = unreadCount.value

  // Optimistic update
  notifications.value.forEach((n) => (n.is_read = 1))
  unreadCount.value = 0

  try {
    await axios.post(
      '/api/mark_all_read.php',
      { type: 'notification', ids },
      { withCredentials: true },
    )
    notificationStore.showSuccess(
      'Erledigt',
      'Alle Benachrichtigungen als gelesen markiert.',
    )
  } catch {
    // Rollback
    notifications.value.forEach((n) => {
      if (ids.includes(n.id)) n.is_read = 0
    })
    unreadCount.value = prevUnread
    notificationStore.showError('Fehler', 'Aktion fehlgeschlagen.')
  } finally {
    markingAll.value = false
  }
}

// ── Öffnen ───────────────────────────────────────────────────────
const openNotification = async (n) => {
  if (!n.is_read) await markRead(n)
  if (n.link) {
    router.push(n.link).catch((err) => {
      if (err?.name === 'NavigationDuplicated') return
      console.error('[openNotification] push échoué:', {
        link: n.link,
        err,
      })
      notificationStore.showError(
        'Navigation fehlgeschlagen',
        `Route "${n.link}" existiert nicht.`,
      )
    })
  } else {
    notificationStore.showInfo(n.title, n.message)
  }
}

// ── Filtres ──────────────────────────────────────────────────────
const applyFilters = () => {
  page.value = 1
  loadNotifications()
}

// ── Lifecycle ────────────────────────────────────────────────────
// Refresh au retour sur l'onglet (cohérent avec AppBar)
const handleVisibilityChange = () => {
  if (document.visibilityState === 'visible') {
    loadNotifications()
  }
}

onMounted(() => {
  loadNotifications()
  document.addEventListener('visibilitychange', handleVisibilityChange)
})

onUnmounted(() => {
  document.removeEventListener('visibilitychange', handleVisibilityChange)
})
</script>

<style scoped>
.notif-list-card {
  overflow: hidden;
}

.notif-item {
  cursor: pointer;
  transition: background 0.15s ease;
}
.notif-item:hover {
  background-color: rgba(0, 0, 0, 0.03);
}

.unread-item {
  background-color: rgba(33, 150, 243, 0.06);
  border-left: 3px solid rgb(var(--v-theme-primary));
}
.unread-item:hover {
  background-color: rgba(33, 150, 243, 0.12);
}

.notif-message {
  white-space: normal;
  line-height: 1.35;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.text-truncate {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.empty-state {
  text-align: center;
  padding: 56px 16px;
}
</style>