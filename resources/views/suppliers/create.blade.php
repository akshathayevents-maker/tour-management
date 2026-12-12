@extends('layouts.app')

@section('title', 'Add supplier')

@section('content')
    <a href="{{ route('suppliers.index') }}" class="inline-flex items-center gap-1.5 text-xs mb-3" style="color: #718096;">
        <svg class="h-3 w-3" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M12.79 5.23a.75.75 0 01-.02 1.06L8.832 10l3.938 3.71a.75.75 0 11-1.04 1.08l-4.5-4.25a.75.75 0 010-1.08l4.5-4.25a.75.75 0 011.06.02z" clip-rule="evenodd" /></svg>
        Suppliers
    </a>

    {{-- Compact header — Meridian navy, matches every other workspace --}}
    <div class="relative overflow-hidden rounded-2xl mb-6" style="background: #FFFFFF; border: 1px solid #E7E2D6; box-shadow: 0 1px 2px rgba(15,23,42,.04);">
        <div class="absolute -top-16 -right-12 h-48 w-48 rounded-full opacity-[0.05] blur-3xl" style="background: radial-gradient(circle, #D98262, transparent 70%);"></div>
        <div class="relative px-6 py-5 sm:px-8">
            <p class="flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.2em] mb-2" style="color: #D98262;">
                <span class="h-px w-6" style="background: #D98262;"></span>
                New Partner
            </p>
            <h1 class="text-[24px] sm:text-[26px] font-semibold tracking-tight" style="color: #172342;">Add supplier</h1>
            <p class="mt-1 text-sm max-w-lg" style="color: #718096;">Build your partner network by adding a hotel, transport provider or other travel partner.</p>
        </div>
    </div>

    {{-- Mobile compact summary --}}
    <div class="md:hidden mb-5 rounded-xl bg-white px-4 py-3 flex items-center justify-between gap-3" style="border: 1px solid #E7E2D6;">
        <div class="min-w-0">
            <p class="text-[11px] font-semibold uppercase tracking-wide" style="color: #94A3B8;">Summary</p>
            <p id="mobile-summary-text" class="text-sm truncate" style="color: #172342;">Fill in the form to build a summary</p>
        </div>
        <span class="shrink-0 inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium" style="background: rgba(215,185,142,.18); color: #B45309;">New supplier</span>
    </div>

    <form method="POST" action="{{ route('suppliers.store') }}" class="pb-24 md:pb-0" id="supplier-form"
          oninput="const nameVal = document.getElementById('name').value.trim();
                   document.getElementById('preview-name').textContent = nameVal || 'New supplier';
                   document.getElementById('preview-initials').textContent = nameVal ? nameVal.split(' ').map(p => p[0]).slice(0,2).join('').toUpperCase() : '—';
                   const typeSel = document.getElementById('type');
                   const typeLabel = typeSel.value ? typeSel.options[typeSel.selectedIndex].text : null;
                   const locationVal = document.getElementById('operating_location').value.trim();
                   document.getElementById('preview-type').textContent = [typeLabel, locationVal].filter(Boolean).join(' · ') || 'Partner profile';
                   const phone = document.getElementById('phone').value.trim();
                   const email = document.getElementById('email').value.trim();
                   const contactEl = document.getElementById('preview-contact');
                   contactEl.innerHTML = '';
                   if (phone) { const p = document.createElement('p'); p.textContent = phone; p.style.color = '#172342'; p.className = 'text-sm'; contactEl.appendChild(p); }
                   if (email) { const p = document.createElement('p'); p.textContent = email; p.style.color = '#718096'; p.className = 'text-sm'; contactEl.appendChild(p); }
                   if (!phone && !email) { const p = document.createElement('p'); p.textContent = 'No contact details yet'; p.style.color = '#94A3B8'; p.className = 'text-xs'; contactEl.appendChild(p); }
                   document.getElementById('mobile-summary-text').textContent = [nameVal, typeLabel].filter(Boolean).join(' · ') || 'Fill in the form to build a summary';">
        @csrf

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-x-8 gap-y-8">
            {{-- Main form --}}
            <div class="lg:col-span-2 rounded-2xl bg-white px-5 sm:px-7" style="border: 1px solid #E7E2D6;">
                {{-- Supplier profile --}}
                <section class="py-5 sm:py-6" style="border-bottom: 1px solid #E7E2D6;">
                    <div class="flex items-baseline gap-2 mb-1">
                        <span class="text-xs font-semibold tabular-nums" style="color: #B45309;">01</span>
                        <h3 class="text-sm font-semibold" style="color: #172342;">Supplier profile</h3>
                    </div>
                    <p class="text-xs mb-3 sm:mb-4" style="color: #718096;">Who is this partner?</p>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="name" class="block text-sm font-medium mb-1.5" style="color: #374151;">Supplier name <span style="color: #D99A28;">*</span></label>
                            <input id="name" name="name" value="{{ old('name') }}" required autofocus
                                   placeholder="Enter supplier's name"
                                   class="block w-full rounded-[10px] text-[15px] py-3 px-3.5" style="border: 1.5px solid #E7E2D6;">
                            @error('name')<p class="mt-1.5 text-xs" style="color: #D99A28;">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="type" class="block text-sm font-medium mb-1.5" style="color: #374151;">Type</label>
                            <select id="type" name="type" class="block w-full rounded-[10px] text-[15px] py-3 px-3.5" style="border: 1.5px solid #E7E2D6;">
                                <option value="">Select type</option>
                                @foreach (\App\Enums\SupplierType::cases() as $type)
                                    <option value="{{ $type->value }}" @selected(old('type') === $type->value)>{{ $type->label() }}</option>
                                @endforeach
                            </select>
                            <p class="mt-1.5 text-xs" style="color: #94A3B8;">Optional — helps you filter your supplier list.</p>
                            @error('type')<p class="mt-1.5 text-xs" style="color: #D99A28;">{{ $message }}</p>@enderror
                        </div>
                        <div class="sm:col-span-2">
                            <label for="operating_location" class="block text-sm font-medium mb-1.5" style="color: #374151;">Operating location</label>
                            <input id="operating_location" name="operating_location" value="{{ old('operating_location') }}"
                                   list="location_options" autocomplete="off"
                                   placeholder="e.g. Goa, Munnar — leave blank if not location-specific"
                                   class="block w-full rounded-[10px] text-[15px] py-3 px-3.5" style="border: 1.5px solid #E7E2D6;">
                            <datalist id="location_options">
                                @foreach ($locations as $location)
                                    <option value="{{ $location }}"></option>
                                @endforeach
                            </datalist>
                            <p class="mt-1.5 text-xs" style="color: #94A3B8;">Optional — used to suggest this supplier first when booking a trip to the same destination.</p>
                            @error('operating_location')<p class="mt-1.5 text-xs" style="color: #D99A28;">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </section>

                {{-- Contact details --}}
                <section class="py-5 sm:py-6" style="border-bottom: 1px solid #E7E2D6;">
                    <div class="flex items-baseline gap-2 mb-1">
                        <span class="text-xs font-semibold tabular-nums" style="color: #B45309;">02</span>
                        <h3 class="text-sm font-semibold" style="color: #172342;">Contact details</h3>
                    </div>
                    <p class="text-xs mb-3 sm:mb-4" style="color: #718096;">How can your team reach them?</p>

                    <div class="space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="phone" class="block text-sm font-medium mb-1.5" style="color: #374151;">Phone</label>
                                <input id="phone" name="phone" value="{{ old('phone') }}"
                                       type="tel" inputmode="tel" autocomplete="tel"
                                       class="block w-full rounded-[10px] text-[15px] py-3 px-3.5" style="border: 1.5px solid #E7E2D6;">
                                @error('phone')<p class="mt-1.5 text-xs" style="color: #D99A28;">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="whatsapp" class="block text-sm font-medium mb-1.5" style="color: #374151;">WhatsApp</label>
                                <input id="whatsapp" name="whatsapp" value="{{ old('whatsapp') }}"
                                       placeholder="Optional — leave blank if same as phone"
                                       class="block w-full rounded-[10px] text-[15px] py-3 px-3.5" style="border: 1.5px solid #E7E2D6;">
                                @error('whatsapp')<p class="mt-1.5 text-xs" style="color: #D99A28;">{{ $message }}</p>@enderror
                            </div>
                        </div>
                        <div>
                            <label for="email" class="block text-sm font-medium mb-1.5" style="color: #374151;">Email</label>
                            <input id="email" name="email" type="email" value="{{ old('email') }}"
                                   class="block w-full rounded-[10px] text-[15px] py-3 px-3.5" style="border: 1.5px solid #E7E2D6;">
                            @error('email')<p class="mt-1.5 text-xs" style="color: #D99A28;">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </section>

                {{-- Business details --}}
                <section class="py-5 sm:py-6">
                    <div class="flex items-baseline gap-2 mb-1">
                        <span class="text-xs font-semibold tabular-nums" style="color: #B45309;">03</span>
                        <h3 class="text-sm font-semibold" style="color: #172342;">Business details</h3>
                    </div>
                    <p class="text-xs mb-3 sm:mb-4" style="color: #718096;">Terms and anything your team should remember.</p>

                    <div class="space-y-4">
                        <div>
                            <label for="payment_terms" class="block text-sm font-medium mb-1.5" style="color: #374151;">Payment terms</label>
                            <input id="payment_terms" name="payment_terms" value="{{ old('payment_terms') }}"
                                   placeholder="e.g. 50% advance, balance on arrival"
                                   class="block w-full rounded-[10px] text-[15px] py-3 px-3.5" style="border: 1.5px solid #E7E2D6;">
                            @error('payment_terms')<p class="mt-1.5 text-xs" style="color: #D99A28;">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="notes" class="block text-sm font-medium mb-1.5" style="color: #374151;">Notes</label>
                            <textarea id="notes" name="notes" rows="3"
                                      class="block w-full rounded-[10px] text-[15px] py-3 px-3.5 leading-relaxed" style="border: 1.5px solid #E7E2D6; min-height: 100px">{{ old('notes') }}</textarea>
                            @error('notes')<p class="mt-1.5 text-xs" style="color: #D99A28;">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </section>

                {{-- Desktop actions --}}
                <div class="hidden md:flex items-center justify-end gap-2 py-5" style="border-top: 1px solid #E7E2D6;">
                    <a href="{{ route('suppliers.index') }}" class="inline-flex items-center rounded-lg px-4 py-2.5 text-sm font-medium" style="border: 1px solid #E7E2D6; color: #718096;">Cancel</a>
                    <button type="submit" class="inline-flex items-center rounded-lg px-4 py-2.5 text-sm font-semibold" style="background: #172342; color: #fff;">Create supplier</button>
                </div>
            </div>

            {{-- Sidebar --}}
            <div class="hidden lg:block lg:sticky lg:top-20 lg:self-start space-y-4">
                <div class="rounded-2xl bg-white p-5" style="border: 1px solid #E7E2D6;">
                    <p class="text-[11px] font-semibold uppercase tracking-wide mb-4" style="color: #172342;">Supplier preview</p>
                    <div class="text-center pb-4">
                        <span id="preview-initials" class="mx-auto flex h-14 w-14 items-center justify-center rounded-full text-lg font-semibold" style="background: rgba(23,35,66,.07); color: #172342;">{{ old('name') ? collect(explode(' ', trim(old('name'))))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->join('') : '—' }}</span>
                        <p id="preview-name" class="mt-3 text-sm font-semibold" style="color: #172342;">{{ old('name') ?: 'New supplier' }}</p>
                        <p id="preview-type" class="text-xs" style="color: #94A3B8;">
                            {{ collect([old('type') ? \App\Enums\SupplierType::from(old('type'))->label() : null, old('operating_location')])->filter()->join(' · ') ?: 'Partner profile' }}
                        </p>
                    </div>
                    <div id="preview-contact" class="space-y-1 pt-4" style="border-top: 1px solid #E7E2D6;">
                        @if (old('phone') || old('email'))
                            @if (old('phone'))<p class="text-sm" style="color: #172342;">{{ old('phone') }}</p>@endif
                            @if (old('email'))<p class="text-sm" style="color: #718096;">{{ old('email') }}</p>@endif
                        @else
                            <p class="text-xs" style="color: #94A3B8;">No contact details yet</p>
                        @endif
                    </div>
                </div>

                <div class="rounded-2xl p-5" style="background: #F8F7F3; border: 1px solid #E7E2D6;">
                    <p class="text-[11px] font-semibold uppercase tracking-wide mb-2" style="color: #172342;">What happens next</p>
                    <p class="text-sm leading-relaxed" style="color: #718096;">
                        Once created, this supplier can be linked to trip services and supplier payments.
                    </p>
                </div>
            </div>
        </div>

        {{-- Mobile sticky action bar --}}
        <div class="md:hidden fixed bottom-0 inset-x-0 z-20 bg-white/95 backdrop-blur px-4 py-3 flex items-center gap-2" style="border-top: 1px solid #E7E2D6; padding-bottom: calc(0.75rem + env(safe-area-inset-bottom));">
            <a href="{{ route('suppliers.index') }}" class="flex-1 inline-flex items-center justify-center rounded-lg py-2.5 text-sm font-medium" style="border: 1px solid #E7E2D6; color: #718096;">Cancel</a>
            <button type="submit" class="flex-1 inline-flex items-center justify-center rounded-lg py-2.5 text-sm font-semibold" style="background: #172342; color: #fff;">Create supplier</button>
        </div>
    </form>
@endsection
