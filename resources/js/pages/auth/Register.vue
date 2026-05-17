<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login, privacidad, terminos } from '@/routes';
import { store } from '@/routes/register';

defineOptions({
    layout: {
        title: 'Crear cuenta',
        description: 'Regístrate para usar AgroAsistente GT desde tu móvil o computadora.',
    },
});
</script>

<template>
    <Head title="Crear cuenta" />

    <Form
        v-bind="store.form()"
        :reset-on-success="['password', 'password_confirmation']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-5"
    >
        <div class="grid gap-5">
            <div class="grid gap-2">
                <Label for="name">Nombre completo</Label>
                <Input
                    id="name"
                    type="text"
                    required
                    autofocus
                    :tabindex="1"
                    autocomplete="name"
                    name="name"
                    placeholder="Tu nombre y apellido"
                    class="h-11"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">Correo electrónico</Label>
                <Input
                    id="email"
                    type="email"
                    required
                    :tabindex="2"
                    autocomplete="email"
                    name="email"
                    placeholder="tu-correo@ejemplo.com"
                    class="h-11"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="password">Contraseña</Label>
                <PasswordInput
                    id="password"
                    required
                    :tabindex="3"
                    autocomplete="new-password"
                    name="password"
                    placeholder="Crea una contraseña segura"
                    class="h-11"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation">Confirmar contraseña</Label>
                <PasswordInput
                    id="password_confirmation"
                    required
                    :tabindex="4"
                    autocomplete="new-password"
                    name="password_confirmation"
                    placeholder="Repite tu contraseña"
                    class="h-11"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <div class="grid gap-2">
                <Label for="acepta_terminos" class="flex items-start gap-3 leading-5">
                    <Checkbox
                        id="acepta_terminos"
                        name="acepta_terminos"
                        :tabindex="5"
                        class="mt-0.5"
                    />
                    <span class="text-sm text-gray-700 dark:text-gray-300">
                        Acepto los
                        <TextLink :href="terminos()" class="underline" :tabindex="8">
                            Términos y condiciones
                        </TextLink>
                        y la
                        <TextLink :href="privacidad()" class="underline" :tabindex="9">
                            Política de privacidad
                        </TextLink>
                        .
                    </span>
                </Label>
                <InputError :message="errors.acepta_terminos" />
            </div>

            <Button
                type="submit"
                class="mt-2 h-11 w-full bg-green-600 text-white hover:bg-green-700"
                :tabindex="6"
                :disabled="processing"
                data-test="register-user-button"
            >
                <Spinner v-if="processing" />
                Crear cuenta
            </Button>
        </div>

        <div class="text-center text-sm text-gray-600 dark:text-gray-400">
            ¿Ya tienes cuenta?
            <TextLink
                :href="login()"
                :tabindex="7"
                >Iniciar sesión</TextLink
            >
        </div>
    </Form>
</template>
