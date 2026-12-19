<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';

// « Votre compte a été désactivé. » (R30, Q49 §7) arrive par `?compte=desactive`
// après la coupure d'une session ; un message flash du serveur sert sinon.
defineProps<{ status?: string | null }>();

const page = usePage();
</script>

<template>
    <Head title="Connexion" />

    <Form
        v-bind="store.form()"
        :reset-on-success="['password']"
        :reset-on-error="['password']"
        v-slot="{ errors, processing }"
        class="w-[380px] max-w-full rounded-lg border bg-card p-7 text-card-foreground"
    >
        <div class="flex justify-center pb-[22px]">
            <AppLogo size="lg" />
        </div>

        <p
            v-if="status ?? page.flash?.status"
            class="mb-3 rounded-lg border bg-warning-soft px-3 py-2 text-[12.5px] text-warning"
            role="status"
            data-test="login-status"
        >
            {{ status ?? page.flash?.status }}
        </p>

        <div class="mb-3 flex flex-col gap-[5px]">
            <Label for="email" class="text-[13px] font-semibold">
                Adresse e-mail
            </Label>
            <Input
                id="email"
                type="email"
                name="email"
                required
                v-focus
                autocomplete="username"
                :aria-invalid="errors.email ? true : undefined"
            />
            <InputError :message="errors.email" />
        </div>

        <div class="mb-3 flex flex-col gap-[5px]">
            <Label for="password" class="text-[13px] font-semibold">
                Mot de passe
            </Label>
            <PasswordInput
                id="password"
                name="password"
                required
                autocomplete="current-password"
                :aria-invalid="errors.password ? true : undefined"
            />
            <InputError :message="errors.password" />
        </div>

        <Button
            type="submit"
            class="mt-1 w-full"
            :disabled="processing"
            data-test="login-button"
        >
            <Spinner v-if="processing" />
            Se connecter
        </Button>

        <p class="mt-3.5 text-[12.5px] text-muted-foreground">
            Mot de passe oublié ? Demandez à un administrateur de vous en
            générer un nouveau.
        </p>
    </Form>
</template>
