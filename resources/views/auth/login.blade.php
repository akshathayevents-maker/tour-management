<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Log in · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="preload" as="image" href="{{ asset('images/auth/login-resort-1600.webp') }}" fetchpriority="high">
</head>
<body class="h-full" style="background-color: #faf6ef;">
    <div class="min-h-screen lg:flex">
        {{-- Left: full-bleed destination photo with navy overlay + real HTML copy --}}
        <div class="relative w-full lg:w-[56%] shrink-0 overflow-hidden" style="background-color: #B9693F;">
            <div class="relative h-[42vh] min-h-[280px] lg:h-screen lg:min-h-screen">
                <picture>
                    <source
                        media="(min-width: 1024px)"
                        srcset="{{ asset('images/auth/login-resort-900.webp') }} 900w, {{ asset('images/auth/login-resort-1600.webp') }} 1600w"
                        sizes="56vw"
                        type="image/webp">
                    <source
                        srcset="{{ asset('images/auth/login-resort-900.webp') }} 900w, {{ asset('images/auth/login-resort-1600.webp') }} 1600w"
                        sizes="100vw"
                        type="image/webp">
                    <img
                        src="{{ asset('images/auth/login-resort-1600.jpg') }}"
                        alt="An infinity pool overlooking a tropical coastline at sunset, framed by palm trees"
                        class="absolute inset-0 h-full w-full object-cover"
                        fetchpriority="high"
                        decoding="async">
                </picture>

                {{-- Light legibility wash only — this photo is already dark on the
                     left, so no heavy overlay is needed to keep it premium, not murky. --}}
                <div class="absolute inset-0" style="background: linear-gradient(180deg, rgba(13,19,39,.15) 0%, rgba(13,19,39,0) 30%, rgba(13,19,39,.35) 100%);"></div>

                {{-- Content overlay — one small, beautiful piece of text, nothing else --}}
                <div class="relative z-10 flex h-full flex-col justify-end px-6 py-8 sm:px-10 sm:py-10 lg:px-14 lg:py-14 xl:px-16">
                    <div class="max-w-md">
                        <p class="flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.22em] mb-3" style="color: #e8c893;">
                            <span class="h-px w-6" style="background: #e8c893;"></span>
                            Travel Operations
                        </p>
                        <h1 class="font-serif text-[30px] sm:text-[36px] lg:text-[40px] leading-[1.1] tracking-tight text-white" style="font-family: Georgia, 'Times New Roman', serif;">
                            Every journey,<br>beautifully managed.
                        </h1>
                    </div>
                </div>
            </div>
        </div>

        {{-- Right: warm-ivory auth panel --}}
        <div class="flex flex-1 flex-col justify-center px-6 py-10 sm:px-10 lg:px-16 xl:px-20" style="background-color: #faf6ef;">
            <div class="mx-auto w-full max-w-sm">
                <p class="flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.18em] mb-3" style="color: #D98262;">
                    <span class="h-px w-6" style="background: #D98262;"></span>
                    Agent &amp; operator sign-in
                </p>
                <h2 class="text-[28px] font-semibold tracking-tight" style="color: #172342;">Welcome back</h2>
                <p class="mt-1.5 text-sm" style="color: #6b7280;">Sign in to continue managing your travel business.</p>

                @if ($errors->any())
                    <div class="mt-6 flex items-start gap-2.5 rounded-lg bg-red-50 border border-red-200 px-4 py-3">
                        <svg class="h-4 w-4 mt-0.5 shrink-0 text-red-500" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M18 10A8 8 0 112 10a8 8 0 0116 0zm-7-4a1 1 0 10-2 0v4a1 1 0 00.293.707l2.828 2.829a1 1 0 101.415-1.415L11 9.586V6z" clip-rule="evenodd" /></svg>
                        <div>
                            <p class="text-sm font-medium text-red-800">Unable to sign you in</p>
                            <p class="mt-0.5 text-xs text-red-600">{{ $errors->first() }}</p>
                        </div>
                    </div>
                @endif

                <form method="POST" action="{{ route('login') }}" class="mt-8 space-y-5">
                    @csrf
                    <div>
                        <label for="email" class="block text-sm font-medium mb-1.5" style="color: #374151;">Email address</label>
                        <div class="relative">
                            <svg class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 h-[18px] w-[18px]" style="color: #94a3b8;" viewBox="0 0 20 20" fill="currentColor"><path d="M3 4a2 2 0 00-2 2v1.161l8.441 4.221a1.25 1.25 0 001.118 0L19 7.162V6a2 2 0 00-2-2H3z" /><path d="M19 8.839l-7.77 3.885a2.75 2.75 0 01-2.46 0L1 8.839V14a2 2 0 002 2h14a2 2 0 002-2V8.839z" /></svg>
                            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                                   placeholder="you@agency.com"
                                   class="block w-full rounded-[10px] shadow-sm text-[15px] py-3 pl-11 pr-3.5 transition-shadow"
                                   style="border: 1.5px solid #e4dccb; background: #fff;">
                        </div>
                    </div>
                    <div>
                        <label for="password" class="block text-sm font-medium mb-1.5" style="color: #374151;">Password</label>
                        <div class="relative">
                            <svg class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 h-[18px] w-[18px]" style="color: #94a3b8;" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 1a4.5 4.5 0 00-4.5 4.5V9H5a2 2 0 00-2 2v6a2 2 0 002 2h10a2 2 0 002-2v-6a2 2 0 00-2-2h-.5V5.5A4.5 4.5 0 0010 1zm3 8V5.5a3 3 0 10-6 0V9h6z" clip-rule="evenodd" /></svg>
                            <input id="password" name="password" type="password" required autocomplete="current-password"
                                   placeholder="••••••••"
                                   class="block w-full rounded-[10px] shadow-sm text-[15px] py-3 pl-11 pr-3.5 transition-shadow"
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

                <p class="mt-8 flex items-center justify-center gap-1.5 text-xs" style="color: #94A3B8;">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 1a4.5 4.5 0 00-4.5 4.5V9H5a2 2 0 00-2 2v6a2 2 0 002 2h10a2 2 0 002-2v-6a2 2 0 00-2-2h-.5V5.5A4.5 4.5 0 0010 1zm3 8V5.5a3 3 0 10-6 0V9h6z" clip-rule="evenodd" /></svg>
                    Secure access to your travel workspace
                </p>
            </div>
        </div>
    </div>
</body>
</html>
