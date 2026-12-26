<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <img
        src="/images/brand-mark-light.png"
        alt="BaroHub"
        :class="className"
        v-bind="$attrs"
        draggable="false"
    />
</template>
