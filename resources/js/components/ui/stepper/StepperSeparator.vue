<script setup lang="ts">
import type { HTMLAttributes } from 'vue'
import { cn } from '@/lib/utils'
const props = defineProps<{ class?: HTMLAttributes['class'] }>()
</script>
<template>
  <div data-slot="stepper-separator" :class="cn('mt-4 h-px flex-1 bg-border', props.class)" />
</template>
