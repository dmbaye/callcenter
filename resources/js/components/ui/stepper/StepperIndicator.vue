<script setup lang="ts">
import type { HTMLAttributes } from 'vue'
import { Check } from '@lucide/vue'
import { cn } from '@/lib/utils'
const props = defineProps<{ step: number; active?: boolean; completed?: boolean; class?: HTMLAttributes['class'] }>()
</script>
<template>
  <div data-slot="stepper-indicator" :class="cn(
    'flex size-8 items-center justify-center rounded-full border text-sm font-medium transition-colors',
    completed ? 'border-primary bg-primary text-primary-foreground' : active ? 'border-primary bg-primary/10 text-primary' : 'border-muted-foreground/30 bg-background text-muted-foreground',
    props.class
  )">
    <Check v-if="completed" class="size-4" />
    <span v-else>{{ step }}</span>
  </div>
</template>
