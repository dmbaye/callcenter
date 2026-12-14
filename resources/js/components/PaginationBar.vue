<script setup lang="ts">
import { t } from '@/lib/i18n';
import {
    Pagination,
    PaginationContent,
    PaginationEllipsis,
    PaginationItem,
    PaginationNext,
    PaginationPrevious,
} from '@/components/ui/pagination';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

type PaginationMeta = {
    current_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    last_page: number;
};

const props = withDefaults(
    defineProps<{
        pagination: PaginationMeta;
        itemLabel?: string;
        perPageOptions?: number[];
        showPerPage?: boolean;
    }>(),
    {
        itemLabel: 'résultats',
        perPageOptions: () => [10, 15, 25, 50],
        showPerPage: true,
    },
);

const emit = defineEmits<{
    'update:page': [page: number];
    'update:perPage': [perPage: number];
}>();
</script>

<template>
    <div
        v-if="pagination.total > 0"
        class="flex flex-col items-center justify-between gap-3 sm:flex-row"
    >
        <div class="flex flex-wrap items-center gap-3 text-sm text-muted-foreground">
            <p>
                {{
                    t(':p0–:p1 sur :p2 :p3', {
                        p0: pagination.from ?? 0,
                        p1: pagination.to ?? 0,
                        p2: pagination.total,
                        p3: itemLabel,
                    })
                }}
            </p>
            <label v-if="showPerPage" class="flex items-center gap-2">
                <span>{{ t('Par page') }}</span>
                <Select
                    :model-value="String(pagination.per_page)"
                    @update:model-value="emit('update:perPage', Number($event))"
                >
                    <SelectTrigger class="h-8 w-[4.5rem]">
                        <SelectValue :placeholder="String(pagination.per_page)" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="option in props.perPageOptions"
                            :key="option"
                            :value="String(option)"
                        >
                            {{ option }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </label>
        </div>

        <Pagination
            v-if="pagination.last_page > 1"
            v-slot="{ page }"
            :total="pagination.total"
            :items-per-page="pagination.per_page"
            :page="pagination.current_page"
            :sibling-count="1"
            show-edges
            class="mx-0 w-auto"
            @update:page="emit('update:page', $event)"
        >
            <PaginationContent v-slot="{ items }">
                <PaginationPrevious />
                <template v-for="(item, index) in items" :key="index">
                    <PaginationItem
                        v-if="item.type === 'page'"
                        :value="item.value"
                        :is-active="item.value === page"
                    >
                        {{ item.value }}
                    </PaginationItem>
                    <PaginationEllipsis v-else :index="index" />
                </template>
                <PaginationNext />
            </PaginationContent>
        </Pagination>
    </div>
</template>
