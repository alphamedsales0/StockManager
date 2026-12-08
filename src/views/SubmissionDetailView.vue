<template>
  <v-container fluid class="pa-4 pa-md-6 submission-detail">
    <!-- Page heading -->
    <div class="page-heading mb-6">
      <div class="d-flex align-center ga-3">
        <v-btn
          icon="mdi-arrow-left"
          variant="tonal"
          color="default"
          density="comfortable"
          aria-label="Zurück"
          @click="$router.back()"
        />
        <div class="min-w-0 flex-grow-1">
          <div class="text-overline text-medium-emphasis font-weight-bold">
            STOCKMANAGER / ANFRAGEN
          </div>
          <div class="d-flex align-center flex-wrap ga-2">
            <h1 class="text-h5 text-md-h4 font-weight-bold ma-0">
              Anfrage
              <span class="text-primary">{{ submission?.reference_number || 'Details' }}</span>
            </h1>
            <v-chip
              v-if="submission?.status"
              :color="statusColor(submission.status)"
              size="small"
              variant="tonal"
              label
            >
              <v-icon start size="14">mdi-circle-medium</v-icon>
              {{ statusLabel(submission.status) }}
            </v-chip>
          </div>
          <p class="text-body-2 text-medium-emphasis mt-1 mb-0">
            Kundendaten und übermittelte Formularangaben im Überblick
          </p>
        </div>
      </div>

      <div class="heading-actions d-flex align-center flex-wrap ga-2">
        <v-btn
          v-if="submission?.reference_number"
          variant="tonal"
          color="primary"
          prepend-icon="mdi-content-copy"
          @click="copyReference"
        >
          Referenz kopieren
        </v-btn>
        <v-btn
          icon="mdi-printer-outline"
          variant="outlined"
          aria-label="Drucken"
          title="Drucken"
          @click="printPage"
        />
        <v-btn
          icon="mdi-refresh"
          variant="outlined"
          aria-label="Aktualisieren"
          title="Aktualisieren"
          :loading="loading"
          @click="loadSubmission"
        />
      </div>
    </div>

    <v-progress-linear
      v-if="loading"
      indeterminate
      color="primary"
      rounded
      height="3"
      class="mb-5"
    />

    <v-alert
      v-if="error"
      type="error"
      variant="tonal"
      rounded="lg"
      class="mb-5"
      closable
      @click:close="error = ''"
    >
      {{ error }}
    </v-alert>

    <template v-if="submission && !loading">
      <!-- Summary strip -->
      <v-card class="summary-card mb-5" rounded="xl" variant="flat">
        <v-card-text class="pa-4 pa-md-5">
          <v-row align="center" dense>
            <v-col cols="12" sm="6" md="3">
              <div class="summary-item">
                <v-avatar color="primary" variant="tonal" size="42">
                  <v-icon icon="mdi-file-document-outline" />
                </v-avatar>
                <div class="min-w-0">
                  <div class="summary-label">Referenznummer</div>
                  <div class="summary-value text-truncate">
                    {{ submission.reference_number || '—' }}
                  </div>
                </div>
              </div>
            </v-col>
            <v-col cols="12" sm="6" md="3">
              <div class="summary-item">
                <v-avatar color="info" variant="tonal" size="42">
                  <v-icon icon="mdi-clipboard-text-outline" />
                </v-avatar>
                <div class="min-w-0">
                  <div class="summary-label">Anfragetyp</div>
                  <div class="summary-value">
                    {{ formTypeLabel(submission.form_type) }}
                  </div>
                </div>
              </div>
            </v-col>
            <v-col cols="12" sm="6" md="3">
              <div class="summary-item">
                <v-avatar color="success" variant="tonal" size="42">
                  <v-icon icon="mdi-calendar-clock-outline" />
                </v-avatar>
                <div class="min-w-0">
                  <div class="summary-label">Eingegangen</div>
                  <div class="summary-value">{{ formatDate(submission.created_at) }}</div>
                </div>
              </div>
            </v-col>
            <v-col cols="12" sm="6" md="3">
              <div class="summary-item">
                <v-avatar color="secondary" variant="tonal" size="42">
                  <v-icon icon="mdi-identifier" />
                </v-avatar>
                <div class="min-w-0">
                  <div class="summary-label">Datensatz-ID</div>
                  <div class="summary-value">#{{ submission.id ?? '—' }}</div>
                </div>
              </div>
            </v-col>
          </v-row>
        </v-card-text>
      </v-card>

      <!-- Main information cards -->
      <v-row>
        <v-col cols="12" lg="5">
          <v-card rounded="xl" variant="outlined" class="info-card h-100">
            <div class="card-heading">
              <div class="d-flex align-center ga-3">
                <v-avatar color="primary" variant="tonal" size="44">
                  <v-icon icon="mdi-account-outline" size="22" />
                </v-avatar>
                <div>
                  <div class="text-h6 font-weight-bold">Kunde</div>
                  <div class="text-caption text-medium-emphasis">
                    Persönliche Kontaktinformationen
                  </div>
                </div>
              </div>
              <v-chip size="x-small" variant="tonal" color="primary">
                {{ Object.keys(parsedCustomer || {}).length }} Angaben
              </v-chip>
            </div>

            <v-divider />

            <v-card-text class="pa-0">
              <div
                v-for="(val, key) in parsedCustomer"
                :key="key"
                class="detail-row"
              >
                <div class="detail-label">
                  <v-icon :icon="iconForKey(key)" size="16" class="mr-2" />
                  {{ labelForKey(key) }}
                </div>
                <div class="detail-value">
                  <a
                    v-if="key === 'email' && val"
                    :href="`mailto:${val}`"
                    class="value-link"
                  >
                    {{ val }}
                  </a>
                  <a
                    v-else-if="key === 'phone' && val"
                    :href="`tel:${val}`"
                    class="value-link"
                  >
                    {{ val }}
                  </a>
                  <span v-else>{{ renderValue(val) }}</span>
                </div>
              </div>

              <div v-if="!hasData(parsedCustomer)" class="empty-inline">
                <v-icon icon="mdi-account-off-outline" size="22" />
                <span>Keine Kundendaten vorhanden</span>
              </div>
            </v-card-text>
          </v-card>
        </v-col>

        <v-col cols="12" lg="7">
          <v-card rounded="xl" variant="outlined" class="info-card h-100">
            <div class="card-heading">
              <div class="d-flex align-center ga-3">
                <v-avatar color="info" variant="tonal" size="44">
                  <v-icon icon="mdi-clipboard-list-outline" size="22" />
                </v-avatar>
                <div>
                  <div class="text-h6 font-weight-bold">Formulardetails</div>
                  <div class="text-caption text-medium-emphasis">
                    Vom Kunden übermittelte Angaben
                  </div>
                </div>
              </div>
              <v-chip size="x-small" variant="tonal" color="info">
                {{ Object.keys(parsedForm || {}).length }} Angaben
              </v-chip>
            </div>

            <v-divider />

            <v-card-text class="pa-0">
              <div
                v-for="(val, key) in parsedForm"
                :key="key"
                class="detail-row"
              >
                <div class="detail-label">
                  <v-icon :icon="iconForKey(key)" size="16" class="mr-2" />
                  {{ labelForKey(key) }}
                </div>
                <div class="detail-value">
                  <span v-if="!isComplex(val)">{{ renderValue(val) }}</span>

                  <v-table
                    v-else-if="Array.isArray(val) && val.length > 0 && typeof val[0] === 'object'"
                    density="comfortable"
                    class="mt-2 nested-table"
                  >
                    <thead>
                      <tr>
                        <th v-for="k in Object.keys(val[0])" :key="k">
                          {{ labelForKey(k) }}
                        </th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="(item, i) in val" :key="i">
                        <td v-for="k in Object.keys(item)" :key="k">
                          {{ renderValue(item[k]) }}
                        </td>
                      </tr>
                    </tbody>
                  </v-table>

                  <div
                    v-else-if="Array.isArray(val) && val.length > 0"
                    class="d-flex flex-wrap ga-2 mt-1"
                  >
                    <v-chip
                      v-for="(item, i) in val"
                      :key="i"
                      size="small"
                      variant="tonal"
                      color="primary"
                    >
                      {{ renderValue(item) }}
                    </v-chip>
                  </div>

                  <span
                    v-else-if="Array.isArray(val)"
                    class="text-caption text-medium-emphasis"
                  >
                    Keine Elemente
                  </span>

                  <pre v-else class="json-block">{{ JSON.stringify(val, null, 2) }}</pre>
                </div>
              </div>

              <div v-if="!hasData(parsedForm)" class="empty-inline">
                <v-icon icon="mdi-clipboard-text-off-outline" size="22" />
                <span>Keine Formulardaten vorhanden</span>
              </div>
            </v-card-text>
          </v-card>
        </v-col>
      </v-row>

      <!-- Technical metadata -->
      <v-card rounded="xl" variant="outlined" class="info-card mt-5">
        <div class="card-heading">
          <div class="d-flex align-center ga-3">
            <v-avatar color="secondary" variant="tonal" size="42">
              <v-icon icon="mdi-information-outline" />
            </v-avatar>
            <div>
              <div class="text-subtitle-1 font-weight-bold">Systeminformationen</div>
              <div class="text-caption text-medium-emphasis">
                Technische Metadaten dieser Anfrage
              </div>
            </div>
          </div>
        </div>
        <v-divider />
        <v-card-text>
          <v-row dense>
            <v-col cols="12" sm="6" md="3">
              <div class="metadata-item">
                <span class="metadata-label">Datensatz-ID</span>
                <span class="metadata-value">#{{ submission.id ?? '—' }}</span>
              </div>
            </v-col>
            <v-col v-if="submission.kundennummer" cols="12" sm="6" md="3">
              <div class="metadata-item">
                <span class="metadata-label">Kundennummer</span>
                <span class="metadata-value">{{ submission.kundennummer }}</span>
              </div>
            </v-col>
            <v-col cols="12" sm="6" md="3">
              <div class="metadata-item">
                <span class="metadata-label">Erstellt am</span>
                <span class="metadata-value">{{ formatDate(submission.created_at) }}</span>
              </div>
            </v-col>
            <v-col cols="12" sm="6" md="3">
              <div class="metadata-item">
                <span class="metadata-label">Aktueller Status</span>
                <v-chip
                  size="small"
                  :color="statusColor(submission.status)"
                  variant="tonal"
                  class="align-self-start"
                >
                  {{ statusLabel(submission.status) }}
                </v-chip>
              </div>
            </v-col>
          </v-row>
        </v-card-text>
      </v-card>
    </template>

    <!-- Not found -->
    <v-card
      v-if="!submission && !loading && !error"
      rounded="xl"
      variant="outlined"
      class="empty-state pa-8 pa-md-12 text-center"
    >
      <v-avatar color="secondary" variant="tonal" size="76" class="mb-4">
        <v-icon icon="mdi-file-search-outline" size="38" />
      </v-avatar>
      <h2 class="text-h6 font-weight-bold mb-2">Anfrage nicht gefunden</h2>
      <p class="text-body-2 text-medium-emphasis mb-0">
        Die Referenz <strong>{{ route.params.ref }}</strong> existiert nicht oder ist nicht zugänglich.
      </p>
      <v-btn class="mt-5" variant="tonal" prepend-icon="mdi-arrow-left" @click="$router.back()">
        Zurück zur Übersicht
      </v-btn>
    </v-card>
  </v-container>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import axios from 'axios'
import { useNotificationStore } from '../stores/notifications'

const route = useRoute()
const notificationStore = useNotificationStore()

const submission = ref(null)
const loading = ref(true)
const error = ref('')

// ── Parsing robuste ─────────────────────────────────────────────
const safeParse = (data) => {
  if (!data) return {}
  if (typeof data === 'object') return data
  try {
    return JSON.parse(data)
  } catch {
    return {}
  }
}

const parsedCustomer = computed(() => safeParse(submission.value?.customer_data))
const parsedForm = computed(() => safeParse(submission.value?.form_data))

const hasData = (obj) => obj && Object.keys(obj).length > 0

// ── Détection type ──────────────────────────────────────────────
const isComplex = (v) => v !== null && typeof v === 'object'

// ── Rendu des valeurs ───────────────────────────────────────────
const renderValue = (v) => {
  if (v === null || v === undefined) return '—'
  if (typeof v === 'boolean') return v ? 'Ja' : 'Nein'
  if (v === 'true') return 'Ja'
  if (v === 'false') return 'Nein'
  if (v === '') return '—'
  return String(v)
}

// ── Traduction des clés techniques → libellés ───────────────────
const LABELS = {
  anrede: 'Anrede',
  firstname: 'Vorname',
  lastname: 'Nachname',
  company: 'Firma',
  phone: 'Telefon',
  email: 'E-Mail',
  address: 'Adresse',
  hausnummer: 'Hausnummer',
  plz: 'PLZ',
  ort: 'Ort',
  land: 'Land',
  floor: 'Fußböden',
  doors: 'Türen',
  elevator: 'Aufzug vorhanden',
  elevatorAccess: 'Aufzugzugang',
  elevatorDoorSize: 'Aufzugtüre Maße',
  elevatorInsideSize: 'Aufzugtiefe innen',
  stairs: 'Treppe vorhanden',
  stairWidth: 'Treppenbreite',
  cornerStair: 'Übers Eck',
  stairExit: 'Ausstieg Stockwerk',
  stairSteps: 'Stufenanzahl',
  stairAfterSteps: 'Verlauf nach Stufen',
  railingRemovable: 'Geländer abnehmbar',
  contractType: 'Vertragsart',
  options: 'Optionen',
  devices: 'Geräte',
  agbAccepted: 'AGB akzeptiert',
  datenschutzAccepted: 'Datenschutz akzeptiert',
  id: 'ID',
  uid: 'UID',
  status: 'Status',
  form_type: 'Typ',
  reference_number: 'Referenz',
  created_at: 'Erstellt am',
  kundennummer: 'Kundennummer',
}

const labelForKey = (key) => LABELS[key] ?? key

// ── Icônes par clé ──────────────────────────────────────────────
const ICONS = {
  anrede: 'mdi-account-tie',
  firstname: 'mdi-account',
  lastname: 'mdi-account',
  company: 'mdi-domain',
  phone: 'mdi-phone',
  email: 'mdi-email',
  address: 'mdi-map-marker',
  hausnummer: 'mdi-home',
  plz: 'mdi-post',
  ort: 'mdi-city',
  land: 'mdi-flag',
  floor: 'mdi-layers',
  doors: 'mdi-door',
  elevator: 'mdi-elevator',
  stairs: 'mdi-stairs',
  contractType: 'mdi-file-sign',
  options: 'mdi-checkbox-multiple-marked',
  devices: 'mdi-devices',
  agbAccepted: 'mdi-check-circle',
  datenschutzAccepted: 'mdi-shield-check',
}

const iconForKey = (key) => ICONS[key] ?? 'mdi-circle-small'

// ── Statuts & types ─────────────────────────────────────────────
const statusColor = (s) => {
  switch (s) {
    case 'pending': return 'warning'
    case 'in_progress': return 'info'
    case 'completed': return 'success'
    case 'cancelled': return 'error'
    default: return 'grey'
  }
}

const statusLabel = (s) => {
  switch (s) {
    case 'pending': return 'Ausstehend'
    case 'in_progress': return 'In Bearbeitung'
    case 'completed': return 'Abgeschlossen'
    case 'cancelled': return 'Storniert'
    default: return s || '—'
  }
}

const formTypeColor = (t) => {
  switch (t) {
    case 'installation': return 'primary'
    case 'maintenance': return 'info'
    case 'service': return 'success'
    default: return 'grey'
  }
}

const formTypeLabel = (t) => {
  switch (t) {
    case 'installation': return 'Installation'
    case 'maintenance': return 'Wartungsvertrag'
    case 'service': return 'Service'
    default: return t || '—'
  }
}

// ── Formatage date ──────────────────────────────────────────────
const formatDate = (d) => {
  if (!d) return '—'
  try {
    const date = new Date(d.replace(' ', 'T'))
    return date.toLocaleString('de-DE', {
      day: '2-digit', month: '2-digit', year: 'numeric',
      hour: '2-digit', minute: '2-digit',
    })
  } catch {
    return String(d)
  }
}

// ── Actions ─────────────────────────────────────────────────────
const copyReference = async () => {
  if (!submission.value?.reference_number) return
  try {
    await navigator.clipboard.writeText(submission.value.reference_number)
    notificationStore.showSuccess('Kopiert', 'Referenz in Zwischenablage kopiert.')
  } catch {
    notificationStore.showError('Fehler', 'Kopieren fehlgeschlagen.')
  }
}

const printPage = () => window.print()

// ── Chargement ──────────────────────────────────────────────────
const loadSubmission = async () => {
  loading.value = true
  error.value = ''
  try {
    const res = await axios.get('/api/get_submission.php', {
      params: { ref: route.params.ref },
      withCredentials: true,
    })
    if (res.data?.success) {
      submission.value = res.data.submission
    } else {
      error.value = res.data?.error || 'Anfrage nicht gefunden'
    }
  } catch (e) {
    console.error('[SubmissionDetail] Erreur:', {
      status: e?.response?.status,
      data: e?.response?.data,
      message: e?.message,
    })
    error.value = e?.response?.data?.error || e?.message || 'Fehler beim Laden'
  } finally {
    loading.value = false
  }
}

onMounted(loadSubmission)
</script>

<style scoped>
.submission-detail {
  max-width: 1500px;
  margin-inline: auto;
}

.page-heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 18px;
}

.heading-actions {
  margin-left: auto;
}

.summary-card {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  background:
    linear-gradient(
      115deg,
      rgba(var(--v-theme-primary), 0.075),
      rgba(var(--v-theme-surface), 0.96) 58%
    );
}

.summary-item {
  display: flex;
  align-items: center;
  gap: 12px;
  min-height: 58px;
  padding: 8px 12px;
}

.summary-label,
.metadata-label {
  display: block;
  margin-bottom: 4px;
  color: rgb(var(--v-theme-on-surface-variant));
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.055em;
  text-transform: uppercase;
}

.summary-value {
  color: rgb(var(--v-theme-on-surface));
  font-size: 14px;
  font-weight: 700;
  line-height: 1.4;
}

.info-card {
  height: 100%;
  overflow: hidden;
  border-color: rgba(var(--v-border-color), var(--v-border-opacity));
  transition: border-color 180ms ease, box-shadow 180ms ease, transform 180ms ease;
}

.info-card:hover {
  border-color: rgba(var(--v-theme-primary), 0.35);
  box-shadow: 0 8px 28px rgba(0, 0, 0, 0.055);
  transform: translateY(-1px);
}

.card-heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 20px;
}

.detail-row {
  display: grid;
  grid-template-columns: minmax(125px, 0.85fr) minmax(0, 1.4fr);
  align-items: start;
  gap: 16px;
  padding: 15px 20px;
  border-bottom: 1px solid rgba(var(--v-border-color), 0.65);
}

.detail-row:last-child {
  border-bottom: none;
}

.detail-label {
  display: flex;
  align-items: center;
  color: rgb(var(--v-theme-on-surface-variant));
  font-size: 12px;
  font-weight: 650;
  line-height: 1.5;
}

.detail-label :deep(.v-icon) {
  flex: 0 0 auto;
  opacity: 0.75;
}

.detail-value {
  min-width: 0;
  color: rgb(var(--v-theme-on-surface));
  font-size: 14px;
  font-weight: 500;
  line-height: 1.55;
  overflow-wrap: anywhere;
}

.value-link {
  color: rgb(var(--v-theme-primary));
  text-decoration: none;
  font-weight: 600;
}

.value-link:hover {
  text-decoration: underline;
}

.empty-inline {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
  padding: 28px 16px;
  color: rgb(var(--v-theme-on-surface-variant));
  font-size: 13px;
}

.metadata-item {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 3px;
  min-height: 62px;
  padding: 10px 12px;
  border-radius: 10px;
  background: rgba(var(--v-theme-surface-variant), 0.32);
}

.metadata-value {
  color: rgb(var(--v-theme-on-surface));
  font-size: 14px;
  font-weight: 650;
  overflow-wrap: anywhere;
}

.nested-table {
  overflow: hidden;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 10px;
}

.nested-table :deep(th) {
  background: rgba(var(--v-theme-primary), 0.07);
  color: rgb(var(--v-theme-on-surface));
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  white-space: nowrap;
}

.nested-table :deep(td) {
  font-size: 13px;
}

.json-block {
  max-height: 300px;
  overflow: auto;
  margin: 0;
  padding: 13px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 10px;
  background: rgba(var(--v-theme-surface-variant), 0.35);
  font-family: 'SFMono-Regular', Consolas, monospace;
  font-size: 12px;
  line-height: 1.55;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}

.empty-state {
  max-width: 720px;
  margin: 48px auto;
  border-style: dashed;
}

@media (max-width: 700px) {
  .page-heading {
    align-items: flex-start;
  }

  .heading-actions {
    width: 100%;
    margin-left: 52px;
  }

  .heading-actions :deep(.v-btn) {
    flex: 1 1 auto;
  }

  .summary-item {
    padding-inline: 4px;
  }

  .card-heading {
    padding: 16px;
  }

  .detail-row {
    grid-template-columns: 1fr;
    gap: 5px;
    padding: 13px 16px;
  }
}

@media print {
  .submission-detail {
    max-width: none;
    padding: 0 !important;
  }

  .page-heading > :deep(.v-btn),
  .heading-actions,
  .v-progress-linear {
    display: none !important;
  }

  .summary-card,
  .info-card {
    break-inside: avoid;
    box-shadow: none !important;
    transform: none !important;
  }

  .info-card {
    margin-bottom: 12px;
  }

  .detail-row {
    break-inside: avoid;
  }
}
</style>
