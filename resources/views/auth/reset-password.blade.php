<x-auth-page title="Choose a password" eyebrow="Account access" heading="Choose a password" intro="You will use it with your email address to sign in." problem="Your password was not saved">
    <form method="POST" action="{{ route('password.update') }}" class="mt-8 space-y-5">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div>
            <label for="email" class="block text-sm font-medium mb-1.5" style="color: #374151;">Email address</label>
            <div class="relative">
                <svg class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 h-[18px] w-[18px]" style="color: #94a3b8;" viewBox="0 0 20 20" fill="currentColor"><path d="M3 4a2 2 0 00-2 2v1.161l8.441 4.221a1.25 1.25 0 001.118 0L19 7.162V6a2 2 0 00-2-2H3z" /><path d="M19 8.839l-7.77 3.885a2.75 2.75 0 01-2.46 0L1 8.839V14a2 2 0 002 2h14a2 2 0 002-2V8.839z" /></svg>
                <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required autocomplete="username"
                       class="block w-full rounded-[10px] shadow-sm text-[15px] py-3 pl-11 pr-3.5 transition-shadow focus:outline-2 focus:outline-offset-1 focus:outline-[#D98262]"
                       style="border: 1.5px solid #e4dccb; background: #fff;">
            </div>
        </div>
        <div>
            <label for="password" class="block text-sm font-medium mb-1.5" style="color: #374151;">New password</label>
            <div class="relative">
                <svg class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 h-[18px] w-[18px]" style="color: #94a3b8;" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 1a4.5 4.5 0 00-4.5 4.5V9H5a2 2 0 00-2 2v6a2 2 0 002 2h10a2 2 0 002-2v-6a2 2 0 00-2-2h-.5V5.5A4.5 4.5 0 0010 1zm3 8V5.5a3 3 0 10-6 0V9h6z" clip-rule="evenodd" /></svg>
                <input id="password" name="password" type="password" required autofocus minlength="8" aria-describedby="password-hint" autocomplete="new-password"
                       class="block w-full rounded-[10px] shadow-sm text-[15px] py-3 pl-11 pr-3.5 transition-shadow focus:outline-2 focus:outline-offset-1 focus:outline-[#D98262]"
                       style="border: 1.5px solid #e4dccb; background: #fff;">
            </div>
            <p id="password-hint" class="mt-1.5 text-xs" style="color: #6b7280;">At least 8 characters.</p>
        </div>
        <div>
            <label for="password_confirmation" class="block text-sm font-medium mb-1.5" style="color: #374151;">Type it again</label>
            <div class="relative">
                <svg class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 h-[18px] w-[18px]" style="color: #94a3b8;" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 1a4.5 4.5 0 00-4.5 4.5V9H5a2 2 0 00-2 2v6a2 2 0 002 2h10a2 2 0 002-2v-6a2 2 0 00-2-2h-.5V5.5A4.5 4.5 0 0010 1zm3 8V5.5a3 3 0 10-6 0V9h6z" clip-rule="evenodd" /></svg>
                <input id="password_confirmation" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password"
                       class="block w-full rounded-[10px] shadow-sm text-[15px] py-3 pl-11 pr-3.5 transition-shadow focus:outline-2 focus:outline-offset-1 focus:outline-[#D98262]"
                       style="border: 1.5px solid #e4dccb; background: #fff;">
            </div>
        </div>
        <button type="submit"
                class="w-full rounded-[10px] text-white text-sm font-semibold py-3 active:scale-[0.99] transition-all shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2"
                style="background: #D98262; box-shadow: 0 6px 16px -6px rgba(217,130,98,.35);"
                onmouseover="this.style.background='#B9693F'" onmouseout="this.style.background='#D98262'">
            Save password
        </button>
    </form>
</x-auth-page>
