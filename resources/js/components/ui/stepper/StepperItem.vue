<script setup lang="ts">
import type { HTMLAttributes } from 'vue'
import { cn } from '@/lib/utils'

const props = defineProps<{ step: number; active?: boolean; completed?: boolean; class?: HTMLAttributes['class'] }>()
</script>
<template>
  <div data-slot="stepper-item" :data-state="completed ? 'completed' : active ? 'active' : 'inactive'" :class="cn('group relative flex flex-1 flex-col items-center gap-2', props.class)">
    <slot />
  </div>
</template>
