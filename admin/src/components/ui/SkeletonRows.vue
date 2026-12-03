<script setup lang="ts">
withDefaults(
  defineProps<{
    rows?: number;
    cols?: number;
  }>(),
  { rows: 5, cols: 5 },
);
</script>

<template>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th v-for="col in cols" :key="col" class="th">
            <div class="h-3 w-16 animate-pulse rounded bg-line"></div>
          </th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in rows" :key="row">
          <td v-for="col in cols" :key="col" class="td">
            <div class="h-4 animate-pulse rounded bg-line" :class="col === 1 ? 'w-40' : 'w-20'"></div>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
