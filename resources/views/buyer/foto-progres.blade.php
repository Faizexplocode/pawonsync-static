@extends('layouts.phone')

@section('title', 'Foto Progres')

@section('content')
    <x-app-bar title="Foto Progres" :subtitle="$order['title']" :back="route('buyer.pesanan.detail', $order['id'])" />

    <main class="stagger flex-1 space-y-4 bg-cream px-5 pb-6 pt-4">
        @forelse ($photos as $photo)
            <section class="surface space-y-3 p-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-[15px] font-semibold text-ink">{{ $photo['label'] }}</h2>
                    <span class="text-[12px] text-muted">{{ $photo['waktu'] }}</span>
                </div>
                @if ($photo['foto'])
                    <img src="{{ $photo['foto'] }}" alt="Foto {{ $photo['label'] }}" class="w-full rounded-[16px] object-cover" />
                @else
                    <p class="text-[12px] text-muted">Belum ada foto untuk tahap ini.</p>
                @endif
            </section>
        @empty
            <x-empty-state title="Belum ada progres">Dapur belum memperbarui tahap pesanan ini.</x-empty-state>
        @endforelse

        <x-alert tone="info">Berikutnya: foto tahap selanjutnya muncul otomatis saat dapur memperbarui milestone.</x-alert>
    </main>
@endsection
