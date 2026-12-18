<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
</script>

<template>
    <Head title="Accès refusé" />

    <div class="grid flex-1 place-items-center px-6 py-8">
        <div
            class="w-[380px] max-w-full rounded-lg border bg-card p-7 text-center text-card-foreground"
            role="alert"
        >
            <h1 class="mb-5 text-lg leading-tight font-semibold">
                Vous n'avez pas accès à cette page.
            </h1>
            <Button as-child>
                <Link :href="dashboard()">Retour au tableau de bord</Link>
            </Button>
        </div>
    </div>
</template>
