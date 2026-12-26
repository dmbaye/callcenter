<script setup lang="ts">
import { AtSign, MessageCircle, MessagesSquare, Paperclip, Send } from '@lucide/vue';
</script>

<template>
    <div class="mk-stage rounded-[28px] p-5 sm:p-8" aria-hidden="true">
        <div class="mk-mock mx-auto max-w-md overflow-hidden text-left">
            <div class="flex items-center justify-between border-b px-4 py-2.5">
                <div>
                    <p class="text-xs font-bold text-heading">Boîte de réception</p>
                    <p class="text-[11px] text-muted-foreground">3 canaux connectés</p>
                </div>
                <span class="inline-flex items-center gap-1 rounded-full bg-positive/10 px-2 py-0.5 text-[11px] font-semibold text-positive">
                    <span class="size-1.5 rounded-full bg-positive" />
                    En ligne
                </span>
            </div>

            <div class="grid grid-cols-[120px_1fr]">
                <div class="border-r bg-muted/20 p-2">
                    <div class="space-y-1.5">
                        <div class="rounded-lg bg-primary/10 p-2">
                            <div class="flex items-center gap-1.5">
                                <span class="flex size-5 items-center justify-center rounded-full bg-[#25D366]/15 text-[#128C7E]">
                                    <MessageCircle class="size-3" />
                                </span>
                                <span class="truncate text-[10px] font-semibold text-heading">Awa D.</span>
                            </div>
                            <p class="mt-1 truncate text-[9px] text-muted-foreground">Bonjour, je veux...</p>
                        </div>
                        <div class="rounded-lg p-2">
                            <div class="flex items-center gap-1.5">
                                <span class="flex size-5 items-center justify-center rounded-full bg-[#1877F2]/10 text-[#1877F2]">
                                    <MessagesSquare class="size-3" />
                                </span>
                                <span class="truncate text-[10px] font-semibold text-heading">Moussa K.</span>
                            </div>
                            <p class="mt-1 truncate text-[9px] text-muted-foreground">Prix de l'offre ?</p>
                        </div>
                        <div class="rounded-lg p-2">
                            <div class="flex items-center gap-1.5">
                                <span class="flex size-5 items-center justify-center rounded-full bg-[#E1306C]/10 text-[#E1306C]">
                                    <AtSign class="size-3" />
                                </span>
                                <span class="truncate text-[10px] font-semibold text-heading">Fatou S.</span>
                            </div>
                            <p class="mt-1 truncate text-[9px] text-muted-foreground">Merci beaucoup !</p>
                        </div>
                    </div>
                </div>

                <div class="flex min-w-0 flex-col p-3">
                    <div class="mb-3 flex items-center gap-2 border-b pb-2">
                        <span class="flex size-6 items-center justify-center rounded-full bg-[#25D366]/15 text-[#128C7E]">
                            <MessageCircle class="size-3.5" />
                        </span>
                        <div class="min-w-0">
                            <p class="truncate text-[11px] font-semibold text-heading">Awa Diarra</p>
                            <p class="text-[9px] text-muted-foreground">WhatsApp · Assignée à vous</p>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <div class="max-w-[85%] rounded-2xl rounded-tl-sm bg-muted px-3 py-2 text-[10px] text-foreground">
                            Bonjour, je voudrais avoir des infos sur votre offre.
                        </div>
                        <div class="ml-auto max-w-[85%] rounded-2xl rounded-tr-sm bg-primary px-3 py-2 text-[10px] text-white">
                            Bonjour Awa ! Je vous envoie les détails tout de suite.
                        </div>
                        <div class="max-w-[85%] rounded-2xl rounded-tl-sm bg-muted px-3 py-2 text-[10px] text-foreground">
                            Merci, j'attends 😊
                        </div>
                    </div>

                    <div class="mt-3 flex items-center gap-2 rounded-full border bg-background px-3 py-2">
                        <Paperclip class="size-3.5 text-muted-foreground" />
                        <span class="flex-1 text-[10px] text-muted-foreground">Écrire une réponse...</span>
                        <span class="flex size-5 items-center justify-center rounded-full bg-primary text-white">
                            <Send class="size-2.5" />
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
