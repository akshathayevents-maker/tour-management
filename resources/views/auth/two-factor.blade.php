<x-auth-page title="Two-step login" eyebrow="One more step" heading="Type the code from your app" intro="Open your authenticator app and type the 6-digit code shown for this account." problem="Unable to sign you in">
    <form method="POST" action="{{ route('login.two-factor') }}" class="mt-8 space-y-5">
        @csrf
        <div>
            <label for="code" class="block text-sm font-medium mb-1.5" style="color: #374151;">Code</label>
            <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" required autofocus maxlength="30"
                   placeholder="123 456"
                   class="block w-full rounded-[10px] shadow-sm text-[20px] tracking-widest py-3 px-3.5 transition-shadow focus:outline-2 focus:outline-offset-1 focus:outline-[#D98262]"
                   style="border: 1.5px solid #e4dccb; background: #fff;">
            <p class="mt-1.5 text-xs" style="color: #6b7280;">Lost your phone? Type one of your recovery codes instead, like <span class="font-mono">k7f2m-9xq4d</span>.</p>
        </div>
        <button type="submit"
                class="w-full rounded-[10px] text-white text-sm font-semibold py-3 active:scale-[0.99] transition-all bg-[#D98262] hover:bg-[#B9693F] shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2"
                style="box-shadow: 0 6px 16px -6px rgba(217,130,98,.35);">
            Sign in
        </button>
        <p class="text-center text-sm"><a href="{{ route('login') }}" style="color: #6b7280;" class="underline">Start again</a></p>
    </form>
</x-auth-page>
