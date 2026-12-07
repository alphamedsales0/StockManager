<template>
  <v-container>
    <v-btn prepend-icon="mdi-arrow-left" variant="text" @click="$router.back()">
      Zurück
    </v-btn>

    <v-progress-linear v-if="loading" indeterminate color="primary" class="my-4" />

    <v-alert v-if="error" type="error" class="mt-4">{{ error }}</v-alert>

    <v-card v-if="submission" class="mt-4">
      <v-card-title>
        Anfrage {{ submission.reference_number }}
      </v-card-title>
      <v-card-subtitle>
        Typ: {{ submission.form_type }} · Status: {{ submission.status }} · {{ submission.created_at }}
      </v-card-subtitle>

      <v-card-text>
        <h3 class="text-h6 mb-2">Kunde</h3>
        <v-table density="compact">
          <tbody>
            <tr v-for="(val, key) in parsedCustomer" :key="key">
              <td class="font-weight-medium" style="width: 200px">{{ key }}</td>
              <td>{{ renderValue(val) }}</td>
            </tr>
          </tbody>
        </v-table>

        <h3 class="text-h6 mb-2 mt-6">Details</h3>
        <v-table density="compact">
          <tbody>
            <tr v-for="(val, key) in parsedForm" :key="key">
              <td class="font-weight-medium" style="width: 200px">{{ key }}</td>
              <td>
                <!-- Cas 1 : valeur simple -->
                <span v-if="!isComplex(val)">{{ renderValue(val) }}</span>

                <!-- Cas 2 : tableau -->
                <!-- Cas 2 : tableau -->
<v-table v-else-if="Array.isArray(val)" density="compact" class="mt-1">
  <thead>
    <tr>
      <th v-for="k in Object.keys(val[0] || {})" :key="k">{{ k }}</th>
    </tr>
  </thead>
  <tbody>
    <tr v-for="(item, i) in val" :key="i">
      <td v-for="k in Object.keys(item)" :key="k">{{ renderValue(item[k]) }}</td>
    </tr>
  </tbody>
</v-table>

                <!-- Cas 3 : objet -->
                <pre v-else class="text-caption">{{ JSON.stringify(val, null, 2) }}</pre>
              </td>
            </tr>
          </tbody>
        </v-table>
      </v-card-text>
    </v-card>
  </v-container>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import axios from 'axios'

const route = useRoute()
const submission = ref(null)
const loading = ref(true)
const error = ref('')

// Parse robuste : accepte string JSON, objet déjà parsé, null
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

// Détecte si une valeur est un objet/tableau
const isComplex = (v) => v !== null && typeof v === 'object'

// Rend une valeur simple lisible
const renderValue = (v) => {
  if (v === null || v === undefined) return '—'
  if (typeof v === 'boolean') return v ? 'Ja' : 'Nein'
  if (v === 'true') return 'Ja'
  if (v === 'false') return 'Nein'
  if (v === '') return '—'
  return String(v)
}

onMounted(async () => {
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
})
</script>