<script setup lang="ts">
/** Kartu testimoni desktop. Rating & kutipan dikirim induk. */
defineProps<{ name: string; quote: string; rating: number }>();
</script>

<template>
  <figure class="flex flex-col gap-3 rounded-2xl border border-black/5 bg-surface p-6 shadow-sm transition-shadow duration-200 hover:shadow-md">
    <StarRating :rating="rating" :size="14" class="[&_span]:text-muted-strong" />
    <blockquote class="text-[14px] leading-relaxed text-ink/85">
      “{{ quote }}”
    </blockquote>
    <figcaption class="mt-auto flex items-center gap-2 pt-1">
      <span class="flex h-9 w-9 items-center justify-center rounded-full bg-pastel-lilac/60 text-[13px] font-700 text-brand-teal-dark" aria-hidden="true">
        {{ name.charAt(0) }}
      </span>
      <span class="text-[13px] font-600 text-ink">— {{ name }}</span>
    </figcaption>
  </figure>
</template>
