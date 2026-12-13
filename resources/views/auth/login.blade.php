<x-auth-page title="Log in" eyebrow="Agent & operator sign-in" heading="Welcome back" intro="Sign in to continue managing your travel business." problem="Unable to sign you in">
    <form method="POST" action="{{ route('login') }}" class="mt-8 space-y-5">
        @csrf
        <div>
            <label for="email" class="block text-sm font-medium mb-1.5" style="color: #374151;">Email address</label>
            <div class="relative">
                <svg class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 h-[18px] w-[18px]" style="color: #94a3b8;" viewBox="0 0 20 20" fill="currentColor"><path d="M3 4a2 2 0 00-2 2v1.161l8.441 4.221a1.25 1.25 0 001.118 0L19 7.162V6a2 2 0 00-2-2H3z" /><path d="M19 8.839l-7.77 3.885a2.75 2.75 0 01-2.46 0L1 8.839V14a2 2 0 002 2h14a2 2 0 002-2V8.839z" /></svg>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                       placeholder="you@agency.com"
                       class="block w-full rounded-[10px] shadow-sm text-[15px] py-3 pl-11 pr-3.5 transition-shadow focus:outline-2 focus:outline-offset-1 focus:outline-[#D98262]"
                       style="border: 1.5px solid #e4dccb; background: #fff;">
            </div>
        </div>
        <div>
            <label for="password" class="block text-sm font-medium mb-1.5" style="color: #374151;">Password</label>
            <div class="relative">
                <svg class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 h-[18px] w-[18px]" style="color: #94a3b8;" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 1a4.5 4.5 0 00-4.5 4.5V9H5a2 2 0 00-2 2v6a2 2 0 002 2h10a2 2 0 002-2v-6a2 2 0 00-2-2h-.5V5.5A4.5 4.5 0 0010 1zm3 8V5.5a3 3 0 10-6 0V9h6z" clip-rule="evenodd" /></svg>
                <input id="password" name="password" type="password" required autocomplete="current-password"
                       placeholder="••••••••"
                       class="block w-full rounded-[10px] shadow-sm text-[15px] py-3 pl-11 pr-3.5 transition-shadow focus:outline-2 focus:outline-offset-1 focus:outline-[#D98262]"
                       style="border: 1.5px solid #e4dccb; background: #fff;">
            </div>
        </div>
        <label class="flex items-center gap-2 text-sm select-none" style="color: #4b5563;">
            <input type="checkbox" name="remember" class="rounded" style="border-color: #cbd5e1; color: #D98262;">
            Remember me
        </label>
        <button type="submit"
                class="w-full rounded-[10px] text-white text-sm font-semibold py-3 active:scale-[0.99] transition-all shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2"
                style="background: #D98262; box-shadow: 0 6px 16px -6px rgba(217,130,98,.35);"
                onmouseover="this.style.background='#B9693F'" onmouseout="this.style.background='#D98262'">
            Sign in
        </button>
    </form>
</x-auth-page>
