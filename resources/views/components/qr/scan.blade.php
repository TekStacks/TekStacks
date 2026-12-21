@props(['owner', 'logo' => null, 'logoDark' => null, 'public', 'lost' => false, 'settings', 'shown', 'code' => null, 'sent' => false, 'preview' => false, 'noun' => 'device', 'reward' => null, 'message' => null])

<div class="space-y-6">
    <div class="flex justify-center">
        <span class="inline-flex items-center gap-2 text-xl font-bold text-gray-800 dark:text-gray-100"><x-logo :wordmark="false" />TekStacks</span>
    </div>

    @if ($sent)
        <div class="rounded-xl bg-white p-6 text-center shadow-xs dark:bg-gray-800">
            <h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100">Report sent</h1>
            <p class="mt-2">Thank you. Your details went to {{ $public ? $owner : 'the owner of this '.$noun }}. Someone should contact you soon to arrange getting it back.</p>
        </div>
    @else
        <div class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
            @if ($logo)
                <img src="{{ $logo }}" alt="{{ $owner }}" class="mb-4 h-10 w-auto dark:hidden">
                <img src="{{ $logoDark ?? $logo }}" alt="{{ $owner }}" class="mb-4 hidden h-10 w-auto dark:block">
            @endif
            <h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100">
                {{ $public ? 'This '.$noun.' belongs to '.$owner : 'Found this '.$noun.'?' }}
            </h1>
            @if ($public && $lost)
                <p class="mt-2 font-medium text-red-600 dark:text-red-400">It has been reported missing.</p>
            @endif
            <p class="mt-2">
                @if ($public && $message)
                    {{ $message }}
                @else
                    Leave your details below and we will send them to {{ $public ? $owner : 'the owner of this '.$noun }}. Someone from their team will contact you to arrange getting it back.
                @endif
            </p>

            @if ($public && $shown->isNotEmpty())
                <dl class="mt-4 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                    @foreach ($shown as $label => $value)
                        <dt class="text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                        <dd class="min-w-0 break-words font-medium text-gray-800 dark:text-gray-100">{{ $value }}</dd>
                    @endforeach
                </dl>
            @endif
            @if ($reward)
                <p class="mt-4 rounded-lg bg-green-50 px-3 py-2 text-sm font-medium text-green-800 dark:bg-green-500/10 dark:text-green-300">{{ $reward }}</p>
            @endif
            @if ($public && $settings['contact'])
                <p class="mt-4 text-sm">Contact: <span class="font-medium text-gray-800 dark:text-gray-100">{{ $settings['contact'] }}</span></p>
            @endif
        </div>

        @if ($settings['found_reports'])
            <div class="rounded-xl bg-white p-6 shadow-xs dark:bg-gray-800">
                <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-100">I found this {{ $noun }}</h2>
                <form method="POST" action="{{ $preview ? '#' : route('qr.found', $code) }}" class="mt-4 space-y-4" @if ($preview) onsubmit="return false" @endif>
                    @csrf
                    <input type="hidden" name="shown_at" value="{{ now()->getTimestamp() }}">
                    <div class="hidden" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                    <div>
                        <label for="name" class="block text-sm font-medium text-gray-800 dark:text-gray-100">Your name</label>
                        <input id="name" name="name" value="{{ old('name') }}" required maxlength="120" class="form-input mt-1 w-full">
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="email" class="block text-sm font-medium text-gray-800 dark:text-gray-100">Email</label>
                            <input id="email" name="email" type="email" value="{{ old('email') }}" maxlength="254" class="form-input mt-1 w-full">
                        </div>
                        <div>
                            <label for="phone" class="block text-sm font-medium text-gray-800 dark:text-gray-100">Phone</label>
                            <input id="phone" name="phone" type="tel" value="{{ old('phone') }}" maxlength="40" class="form-input mt-1 w-full">
                        </div>
                    </div>
                    <p class="-mt-2 text-xs">An email address or a phone number, so they can reach you.</p>
                    <div>
                        <label for="where" class="block text-sm font-medium text-gray-800 dark:text-gray-100">Where you found it</label>
                        <input id="where" name="where" value="{{ old('where') }}" maxlength="500" class="form-input mt-1 w-full">
                    </div>
                    <div>
                        <label for="note" class="block text-sm font-medium text-gray-800 dark:text-gray-100">Anything else</label>
                        <textarea id="note" name="note" rows="3" maxlength="2000" class="form-textarea mt-1 w-full">{{ old('note') }}</textarea>
                    </div>
                    @if ($errors->any())
                        <ul class="text-sm text-red-600 dark:text-red-400">
                            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                        </ul>
                    @endif
                    <button type="submit" @disabled($preview) class="btn w-full bg-blue-500 text-white hover:bg-blue-600 disabled:opacity-60">Send report</button>
                </form>
            </div>
        @endif
    @endif

    <p class="text-center text-sm">
        <a href="{{ $preview ? '#' : route('qr.sign-in', $code) }}" class="text-blue-500 hover:text-blue-600">Staff sign in</a>
    </p>
    <p class="text-center text-xs text-gray-400 dark:text-gray-500">
        Equipment labels by <a href="https://{{ config('tenancy.base_domain') }}" class="hover:underline" @if ($preview) onclick="return false" @endif>TekStacks</a>. Your details go only to the owner.
    </p>
</div>
