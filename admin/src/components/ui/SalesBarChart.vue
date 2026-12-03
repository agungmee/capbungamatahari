<script setup lang="ts">
import { computed } from 'vue';

import type { SalesPoint } from '@/api/admin-types';
import { formatRupiah } from '@cbm/shared';

/**
 * Grafik batang penjualan (sales_7d) murni SVG — tanpa library chart
 * agar bundle tetap kecil (keputusan di assignment modul dashboard).
 */
const props = defineProps<{ points: SalesPoint[] }>();

const W = 640;
const H = 230;
const PAD_X = 52;
const PAD_TOP = 14;
const PAD_BOTTOM = 30;
const PAD_RIGHT = 8;

const plotW = W - PAD_X - PAD_RIGHT;
const plotH = H - PAD_TOP - PAD_BOTTOM;

const max = computed(() => Math.max(...props.points.map((p) => p.total), 1));
const slotW = computed(() => plotW / Math.max(props.points.length, 1));
const barW = computed(() => Math.min(slotW.value * 0.55, 56));

function gridY(fraction: number): number {
  return PAD_TOP + plotH * (1 - fraction);
}

function barHeight(total: number): number {
  if (total <= 0) return 0;
  return Math.max((total / max.value) * plotH, 2);
}

function barX(index: number): number {
  return PAD_X + index * slotW.value + (slotW.value - barW.value) / 2;
}

function barY(index: number): number {
  return PAD_TOP + plotH - barHeight(props.points[index].total);
}

/** Ringkas untuk label sumbu Y: 1500000 -> "Rp 1,5 jt". */
function shortRupiah(value: number): string {
  if (value >= 1e9) return `Rp ${(value / 1e9).toLocaleString('id-ID', { maximumFractionDigits: 1 })} M`;
  if (value >= 1e6) return `Rp ${(value / 1e6).toLocaleString('id-ID', { maximumFractionDigits: 1 })} jt`;
  if (value >= 1e3) return `Rp ${(value / 1e3).toLocaleString('id-ID', { maximumFractionDigits: 0 })} rb`;
  return formatRupiah(value);
}

/** "2026-10-07" -> "7/10" (parse manual agar tidak bergantung zona waktu). */
function dayLabel(iso: string): string {
  const [, month, day] = iso.slice(0, 10).split('-');
  return `${Number(day)}/${Number(month)}`;
}
</script>

<template>
  <svg
    :viewBox="`0 0 ${W} ${H}`"
    class="w-full"
    role="img"
    aria-label="Grafik penjualan 7 hari terakhir"
  >
    <g v-for="fraction in [0, 0.5, 1]" :key="fraction">
      <line
        :x1="PAD_X"
        :x2="W - PAD_RIGHT"
        :y1="gridY(fraction)"
        :y2="gridY(fraction)"
        class="stroke-line"
        :stroke-width="fraction === 0 ? 1.4 : 1"
        stroke-dasharray="4 5"
      />
      <text
        :x="PAD_X - 8"
        :y="gridY(fraction) + 3.5"
        text-anchor="end"
        class="fill-muted text-[10px]"
      >
        {{ shortRupiah(max * fraction) }}
      </text>
    </g>
    <g v-for="(point, index) in points" :key="point.date">
      <rect
        :x="barX(index)"
        :y="barY(index)"
        :width="barW"
        :height="barHeight(point.total)"
        rx="4"
        class="fill-teal transition-colors hover:fill-teal-dark"
      >
        <title>{{ dayLabel(point.date) }} — {{ formatRupiah(point.total) }}</title>
      </rect>
      <text
        :x="barX(index) + barW / 2"
        :y="H - PAD_BOTTOM + 18"
        text-anchor="middle"
        class="fill-muted text-[10px]"
      >
        {{ dayLabel(point.date) }}
      </text>
    </g>
  </svg>
</template>
