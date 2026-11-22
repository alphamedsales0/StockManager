<template>
  <v-container fluid class="pa-4 pa-md-6 message-detail">
    <!-- ── Barre supérieure ──────────────────────────────── -->
    <div class="d-flex align-center justify-space-between mb-5 ga-3 flex-wrap">
      <v-btn
        variant="text"
        prepend-icon="mdi-arrow-left"
        class="text-none"
        @click="goBack"
      >
        Zurück zu Nachrichten
      </v-btn>

      <div class="d-flex align-center ga-2">
        <v-btn
          v-if="message && !message.is_read"
          variant="tonal"
          color="primary"
          prepend-icon="mdi-check"
          :loading="marking"
          @click="markAsRead"
        >
          Als gelesen markieren
        </v-btn>
        <v-btn
          variant="text"
          icon="mdi-refresh"
          :loading="loading"
          @click="load"
        />
      </div>
    </div>

    <!-- ── Erreur ──────────────────────────────────────────── -->
    <v-alert
      v-if="error"
      type="error"
      variant="tonal"
      class="mb-4"
      closable
      @click:close="error = null"
    >
      {{ error }}
    </v-alert>

    <!-- ── Squelette de chargement ───────────────────────── -->
    <v-skeleton-loader
      v-if="loading"
      type="article, actions"
      rounded="lg"
    />

    <!-- ── Carte détail ──────────────────────────────────── -->
    <v-card
      v-else-if="message"
      rounded="lg"
      variant="flat"
      class="detail-card"
    >
      <!-- En-tête -->
      <div class="pa-5 pa-md-6 detail-header">
        <div class="d-flex align-start ga-4">
          <v-avatar
            size="52"
            :color="message.is_read ? 'grey-lighten-2' : 'primary'"
            class="text-white font-weight-bold flex-shrink-0"
          >
            {{ senderInitials }}
          </v-avatar>

          <div class="flex-grow-1 min-w-0">
            <div class="d-flex align-center ga-2 flex-wrap">
              <h2 class="text-h6 font-weight-bold text-truncate ma-0">
                {{ message.subject }}
              </h2>
              <v-chip
                v-if="!message.is_read"
                color="error"
                size="x-small"
                variant="flat"
              >
                neu
              </v-chip>
            </div>

            <div class="text-body-2 text-medium-emphasis mt-1">
              <span class="font-weight-medium text-high-emphasis">
                {{ message.sender_name || 'Unbekannter Absender' }}
              </span>
              <span v-if="message.sender_email" class="text-grey">
                &lt;{{ message.sender_email }}&gt;
              </span>
            </div>

            <div class="text-caption text-grey mt-1 d-flex align-center ga-2 flex-wrap">
              <v-icon size="14">mdi-clock-outline</v-icon>
              <span>{{ message.formatted_date }}</span>
              <template v-if="message.receiver_name">
                <span class="text-grey">·</span>
                <v-icon size="14">mdi-account-arrow-right-outline</v-icon>
                <span>an {{ message.receiver_name }}</span>
              </template>
            </div>
          </div>
        </div>
      </div>

      <v-divider />

      <!-- Corps du message -->
      <div class="pa-5 pa-md-6 message-body">
        <div class="text-body-1 message-text" v-html="formattedBody" />
      </div>

      <v-divider />

      <!-- Pied de carte : actions -->
      <div class="pa-4 d-flex flex-wrap align-center justify-space-between ga-3">
        <div class="text-caption text-grey">
          Nachricht #{{ message.id }}
        </div>
        <div class="d-flex align-center ga-2 flex-wrap">
          <v-btn
            v-if="message.sender_email"
            variant="tonal"
            color="primary"
            prepend-icon="mdi-reply"
            @click="replyToSender"
          >
            Antworten
          </v-btn>
          <v-btn
            variant="text"
            prepend-icon="mdi-email-outline"
            @click="goBack"
          >
            Zurück zum Posteingang
          </v-btn>
        </div>
      </div>
    </v-card>

    <!-- ── État vide / introuvable ──────────────────────── -->
    <v-card v-else rounded="lg" variant="flat" class="pa-10 text-center">
      <v-icon size="64" color="grey-lighten-1">mdi-email-off-outline</v-icon>
      <p class="text-subtitle-1 mt-3 mb-1">Nachricht nicht gefunden</p>
      <p class="text-body-2 text-medium-emphasis mb-4">
        Diese Nachricht existiert nicht oder du hast keinen Zugriff darauf.
      </p>
      <v-btn color="primary" variant="tonal" prepend-icon="mdi-arrow-left" @click="goBack">
        Zurück zu Nachrichten
      </v-btn>
    </v-card>
  </v-container>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import axios from 'axios'
import { useNotificationStore } from '../stores/notifications'

const route = useRoute()
const router = useRouter()
const notificationStore = useNotificationStore()

// ── State ────────────────────────────────────────────────────────
const message = ref(null)
const loading = ref(false)
const marking = ref(false)
const error = ref(null)

// ── Computed ─────────────────────────────────────────────────────
const senderInitials = computed(() => {
  const name = message.value?.sender_name?.trim()
  if (!name) return '?'
  const parts = name.split(/\s+/)
  if (parts.length > 1) return (parts[0][0] + parts.at(-1)[0]).toUpperCase()
  return name.substring(0, 2).toUpperCase()
})

const formattedBody = computed(() => {
  const raw = message.value?.message ?? ''
  // Échapper le HTML puis convertir les retours à la ligne en <br>
  const escaped = raw
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;')
  return escaped.replace(/\r?\n/g, '<br>')
})

// ── Chargement ───────────────────────────────────────────────────
const load = async () => {
  const id = route.params.id
  if (!id) {
    error.value = 'Keine Nachrichten-ID angegeben.'
    return
  }

  loading.value = true
  error.value = null
  try {
    const { data } = await axios.get('/api/get_message_detail.php', {
      params: { id },
      withCredentials: true,
    })

    if (data.success && data.message) {
      message.value = data.message
      notificationStore.decrementMessageBadge?.()
    } else {
      error.value = data.message || 'Nachricht konnte nicht geladen werden.'
    }
  } catch (err) {
    console.error(err)
    if (err.response?.status === 401) {
      router.push('/login')
    } else if (err.response?.status === 404) {
      error.value = 'Nachricht nicht gefunden.'
    } else {
      error.value = 'Netzwerkfehler beim Laden der Nachricht.'
    }
  } finally {
    loading.value = false
  }
}

// ── Marquer comme lu ─────────────────────────────────────────────
const markAsRead = async () => {
  if (!message.value || message.value.is_read) return
  marking.value = true
  try {
    await axios.post(
      '/api/mark_read.php',
      { type: 'message', id: message.value.id },
      { withCredentials: true },
    )
    message.value.is_read = 1
  } catch {
    notificationStore.showError('Fehler', 'Konnte nicht als gelesen markiert werden.')
  } finally {
    marking.value = false
  }
}

// ── Navigation ───────────────────────────────────────────────────
const goBack = () => router.push('/messages')

const replyToSender = () => {
  if (!message.value?.sender_email) return
  const subject = message.value.subject?.startsWith('Re:')
    ? message.value.subject
    : `Re: ${message.value.subject || 'Kein Betreff'}`
  router.push({
    path: '/messages/compose',
    query: {
      to: message.value.sender_email,
      subject,
      replyTo: message.value.id,
    },
  })
}

// ── Réagir au changement d'ID (navigation interne) ───────────────
watch(
  () => route.params.id,
  (newId, oldId) => {
    if (newId && newId !== oldId) {
      message.value = null
      load()
    }
  },
)

onMounted(load)
</script>

<style scoped>
.message-detail {
  max-width: 980px;
  margin: 0 auto;
}

.detail-card {
  overflow: hidden;
}

.detail-header {
  background: rgba(0, 0, 0, 0.015);
}

.message-body {
  min-height: 160px;
}

.message-text {
  white-space: normal;
  line-height: 1.65;
  word-wrap: break-word;
  overflow-wrap: anywhere;
}

.text-truncate {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.min-w-0 {
  min-width: 0;
}
</style>