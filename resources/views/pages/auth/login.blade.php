<x-layouts::auth :title="__('Log in')">
    <div class="flex flex-col gap-8">
        <x-auth-header :title="__('Masuk')" :description="__('Pakai email kantor dan kata sandi Anda.')" />

        <!-- Session Status -->
        <x-auth-session-status :status="session('status')" />

        <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-5">
            @csrf

            <!-- Email Address -->
            <flux:input
                name="email"
                :label="__('Email kantor')"
                :value="old('email')"
                type="email"
                required
                autofocus
                autocomplete="email"
                inputmode="email"
                class:input="h-12 text-base"
            />

            <!-- Password -->
            <flux:input
                name="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="current-password"
                class:input="h-12 text-base"
                viewable
            />

            <div class="flex items-center justify-between gap-4">
                <flux:checkbox name="remember" :label="__('Remember me')" :checked="old('remember')" />

                @if (Route::has('password.request'))
                    <flux:link class="text-sm" :href="route('password.request')" wire:navigate>
                        {{ __('Forgot your password?') }}
                    </flux:link>
                @endif
            </div>

            <flux:button variant="primary" type="submit" class="mt-1 h-12 w-full text-base" data-test="login-button">
                {{ __('Log in') }}
            </flux:button>
        </form>

        {{-- Secondary option for accounts that registered a passkey; shown only when the browser supports it. --}}
        <x-passkey-verify placement="after" :separator="__('atau')" />

        <p class="text-sm text-zinc-600 dark:text-zinc-400">
            {{ __('Belum punya akun atau akun terkunci? Hubungi admin sistem atau HR di unit Anda.') }}
        </p>
    </div>
</x-layouts::auth>
