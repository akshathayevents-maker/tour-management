@extends('layouts.app')

@section('title', 'Activity')

@section('content')
    <div class="mb-6">
        <p class="flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.2em] mb-2" style="color: #D98262;">
            <span class="h-px w-6" style="background: #D98262;"></span>
            Activity log
        </p>
        <h1 class="text-[26px] sm:text-[28px] font-semibold tracking-tight" style="color: #172342;">Recent activity</h1>
        <p class="mt-1.5 text-sm" style="color: #718096;">Everything your team has done, most recent first.</p>
    </div>

    <div class="rounded-2xl overflow-hidden" style="background: #FFFFFF; border: 1px solid #E7E2D6;">
        @forelse ($activity as $event)
            <div class="flex items-start gap-3 px-5 py-4" style="{{ !$loop->last ? 'border-bottom: 1px solid #E7E2D6;' : '' }}">
                <span class="mt-1.5 h-1.5 w-1.5 rounded-full shrink-0" style="background: #D98262;"></span>
                <div class="min-w-0 flex-1">
                    <p class="text-sm">
                        <span class="font-semibold" style="color: #172342;">{{ $event->causer?->name ?? 'System' }}</span>
                        <span style="color: #718096;">{{ $event->description }}</span>
                    </p>
                    <p class="text-xs mt-0.5" style="color: #94A3B8;">{{ $event->created_at->diffForHumans() }} &middot; {{ $event->created_at->format('d M Y, h:i A') }}</p>
                </div>
            </div>
        @empty
            <div class="px-5 py-8 text-center">
                <p class="text-sm" style="color: #718096;">No activity yet.</p>
            </div>
        @endforelse
    </div>

    @if ($activity->hasPages())
        <div class="mt-4">
            {{ $activity->links() }}
        </div>
    @endif
@endsection
