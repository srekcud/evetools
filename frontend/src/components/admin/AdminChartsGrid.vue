<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { Bar, Line } from 'vue-chartjs'
import {
  Chart as ChartJS,
  CategoryScale,
  LinearScale,
  BarElement,
  PointElement,
  LineElement,
  ArcElement,
  Title,
  Tooltip,
  Legend,
  Filler,
} from 'chart.js'
import type { AdminChartData } from '@/stores/admin'

ChartJS.register(
  CategoryScale,
  LinearScale,
  BarElement,
  PointElement,
  LineElement,
  ArcElement,
  Title,
  Tooltip,
  Legend,
  Filler
)

const props = defineProps<{
  charts: AdminChartData | null
}>()

const { t, locale } = useI18n()

const ISO_WEEK_LABEL = /^\d{4}-W(\d{2})$/

function weekLabelOf(isoWeek: string): string {
  const match = ISO_WEEK_LABEL.exec(isoWeek)
  if (match === null) throw new Error(`unexpected ISO week label ${isoWeek}`)
  return t('admin.charts.weekLabel', { week: match[1] })
}

function weekdayLabelOf(isoDate: string): string {
  const [year, month, day] = isoDate.split('-').map(Number)
  return new Date(year, month - 1, day).toLocaleDateString(locale.value, { weekday: 'short' })
}

const registrationChartData = computed(() => {
  if (!props.charts?.registrations) return null
  return {
    labels: props.charts.registrations.labels.map(weekLabelOf),
    datasets: [
      {
        label: t('admin.charts.registrations'),
        data: props.charts.registrations.data,
        backgroundColor: 'rgba(6, 182, 212, 0.5)',
        borderColor: 'rgb(6, 182, 212)',
        borderWidth: 1,
      },
    ],
  }
})

const activityChartData = computed(() => {
  if (!props.charts?.activity) return null
  return {
    labels: props.charts.activity.labels.map(weekdayLabelOf),
    datasets: [
      {
        label: t('admin.charts.logins'),
        data: props.charts.activity.logins,
        borderColor: 'rgb(34, 197, 94)',
        backgroundColor: 'rgba(34, 197, 94, 0.1)',
        tension: 0.3,
        fill: true,
      },
    ],
  }
})

const chartOptions = {
  responsive: true,
  maintainAspectRatio: false,
  plugins: {
    legend: {
      display: false,
    },
  },
  scales: {
    x: {
      grid: { color: 'rgba(148, 163, 184, 0.1)' },
      ticks: { color: 'rgb(148, 163, 184)' },
    },
    y: {
      grid: { color: 'rgba(148, 163, 184, 0.1)' },
      ticks: { color: 'rgb(148, 163, 184)' },
    },
  },
}
</script>

<template>
  <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <!-- Registrations Chart -->
    <div class="bg-slate-900 rounded-xl p-6 border border-slate-800">
      <h3 class="text-lg font-semibold text-slate-200 mb-4">{{ t('admin.charts.registrationsPerWeek') }}</h3>
      <div class="h-48">
        <Bar
          v-if="registrationChartData"
          :data="registrationChartData"
          :options="chartOptions"
        />
      </div>
    </div>

    <!-- Activity Chart -->
    <div class="bg-slate-900 rounded-xl p-6 border border-slate-800">
      <h3 class="text-lg font-semibold text-slate-200 mb-4">{{ t('admin.charts.loginsLast7d') }}</h3>
      <div class="h-48">
        <Line
          v-if="activityChartData"
          :data="activityChartData"
          :options="chartOptions"
        />
      </div>
    </div>
  </div>
</template>
