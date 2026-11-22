<template>
  <v-container fluid class="pa-4 pa-md-6">
    <!-- ── Header ─────────────────────────────────────────── -->
    <div class="d-flex flex-wrap align-center justify-space-between ga-3 mb-6">
      <div>
        <h1 class="text-h5 font-weight-bold">Nachrichten</h1>
        <p class="text-body-2 text-medium-emphasis ma-0">
          <template v-if="unreadCount > 0">{{ unreadCount }} ungelesen</template>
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
          @click="loadMessages"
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
          placeholder="Nachrichten durchsuchen…"
          prepend-inner-icon="mdi-magnify"
          hide-details
          clearable
          class="flex-grow-1"
          style="max-width: 380px"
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
      </div>
    </v-card>

    <!-- ── Liste ──────────────────────────────────────────── -->
    <v-card rounded="lg" variant="flat" class="msg-list-card">
      <v-progress-linear v-if="loading" indeterminate color="primary" height="2" />

      <div v-if="!loading && messages.length === 0" class="empty-state">
        <v-icon size="64" color="grey-lighten-1">mdi-message-text-outline</v-icon>
        <p class="text-subtitle-1 mt-3 mb-1">Keine Nachrichten</p>
        <p class="text-body-2 text-medium-emphasis">
          {{ search || filter === 'unread' ? 'Keine Treffer für die aktuellen Filter.' : 'Dein Posteingang ist leer.' }}
        </p>
      </div>

      <v-list v-else lines="two" class="py-0">
        <template v-for="(m, index) in messages" :key="m.id">
          <v-list-item
            :class="{ 'unread-item': !m.is_read }"
            class="msg-item"
            @click="openMessage(m)"
          >
            <template #prepend>
              <v-avatar
                size="42"
                :color="!m.is_read ? 'primary' : 'grey-lighten-2'"
                class="text-white font-weight-bold"
              >
                {{ initials(m.sender_name) }}
              </v-avatar>
            </template>

            <v-list-item-title class="d-flex align-center ga-2">
              <span class="font-weight-medium text-truncate">
                {{ m.sender_name || 'Unbekannter Absender' }}
              </span>
              <v-chip v-if="!m.is_read" color="error" size="x-small" variant="flat">neu</v-chip>
            </v-list-item-title>

            <v-list-item-subtitle class="mt-1">
              <span class="d-block text-body-2 font-weight-medium text-truncate">
                {{ m.subject }}
              </span>
              <span class="text-caption text-medium-emphasis d-block msg-preview mt-1">
                {{ m.preview }}
              </span>
              <span class="text-caption text-grey mt-1 d-inline-block">
                {{ m.formatted_date }}
              </span>
            </v-list-item-subtitle>

            <template #append>
              <div class="d-flex align-center ga-1">
                <v-btn
                  v-if="!m.is_read"
                  icon="mdi-email-open-outline"
                  size="small"
                  variant="text"
                  title="Als gelesen markieren"
                  @click.stop="markRead(m)"
                />
                <v-btn
                  icon="mdi-arrow-right"
                  size="small"
                  variant="text"
                  title="Öffnen"
                  @click.stop="openMessage(m)"
                />
              </div>
            </template>
          </v-list-item>
          <v-divider v-if="index < messages.length - 1" />
        </template>
      </v-list>

      <!-- ── Pagination ──────────────────────────────────── -->
      <div v-if="total > limit" class="d-flex justify-center pa-3">
        <v-pagination
          v-model="page"
          :length="Math.ceil(total / limit)"
          :total-visible="6"
          density="comfortable"
          @update:model-value="loadMessages"
        />
      </div>
    </v-card>
  </v-container>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import axios from 'axios'
import { useNotificationStore } from '../stores/notifications'

const router = useRouter()
const notificationStore = useNotificationStore()

// ── State ────────────────────────────────────────────────────────
const messages = ref([])
const unreadCount = ref(0)
const total = ref(0)
const page = ref(1)
const limit = ref(20)
const loading = ref(false)
const markingAll = ref(false)
const search = ref('')
const filter = ref('all') // 'all' | 'unread'

// ── Helpers ──────────────────────────────────────────────────────
const initials = (name) => {
  if (!name) return '?'
  const parts = name.trim().split(/\s+/)
  if (parts.length > 1) return (parts[0][0] + parts.at(-1)[0]).toUpperCase()
  return name.substring(0, 2).toUpperCase()
}

// ── Laden ────────────────────────────────────────────────────────
const loadMessages = async () => {
  loading.value = true
  try {
    const params = { page: page.value, limit: limit.value }
    if (filter.value === 'unread') params.filter = 'unread'
    if (search.value?.trim()) params.search = search.value.trim()

    const { data } = await axios.get('/api/get_all_messages.php', {
      params,
      withCredentials: true,
    })

    if (data.success) {
      messages.value = data.messages
      unreadCount.value = data.unreadCount
      total.value = data.total
    } else {
      notificationStore.showError('Fehler', data.message || 'Laden fehlgeschlagen')
    }
  } catch (err) {
    console.error(err)
    if (err.response?.status === 401) router.push('/login')
    else notificationStore.showError('Netzwerkfehler', 'Nachrichten konnten nicht geladen werden.')
  } finally {
    loading.value = false
  }
}

// ── Als gelesen markieren (einzeln) ──────────────────────────────
const markRead = async (m) => {
  if (m.is_read) return
  m.is_read = 1
  unreadCount.value = Math.max(0, unreadCount.value - 1)
  try {
    await axios.post('/api/mark_read.php', { type: 'message', id: m.id }, { withCredentials: true })
  } catch {
    m.is_read = 0
    unreadCount.value++
  }
}

// ── Alle als gelesen ─────────────────────────────────────────────
const markAllRead = async () => {
  if (unreadCount.value === 0) return
  markingAll.value = true
  const ids = messages.value.filter((m) => !m.is_read).map((m) => m.id)
  messages.value.forEach((m) => (m.is_read = 1))
  const prev = unreadCount.value
  unreadCount.value = 0

  try {
    await axios.post(
      '/api/mark_all_read.php',
      { type: 'message', ids },
      { withCredentials: true },
    )
    notificationStore.showSuccess('Erledigt', 'Alle Nachrichten als gelesen markiert.')
  } catch {
    messages.value.forEach((m) => {
      if (ids.includes(m.id)) m.is_read = 0
    })
    unreadCount.value = prev
    notificationStore.showError('Fehler', 'Aktion fehlgeschlagen.')
  } finally {
    markingAll.value = false
  }
}

// ── Öffnen ───────────────────────────────────────────────────────
const openMessage = async (m) => {
  if (!m.is_read) await markRead(m)
  router.push(`/message/${m.id}`)
}

// ── Filtres ──────────────────────────────────────────────────────
const applyFilters = () => {
  page.value = 1
  loadMessages()
}

// ── Lifecycle ────────────────────────────────────────────────────
onMounted(loadMessages)
</script>

<style scoped>
.msg-list-card {
  overflow: hidden;
}

.msg-item {
  cursor: pointer;
  transition: background 0.15s ease;
}
.msg-item:hover {
  background-color: rgba(0, 0, 0, 0.03);
}

.unread-item {
  background-color: rgba(33, 150, 243, 0.06);
  border-left: 3px solid rgb(var(--v-theme-primary));
}
.unread-item:hover {
  background-color: rgba(33, 150, 243, 0.12);
}

.msg-preview {
  display: -webkit-box;
  -webkit-line-clamp: 1;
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