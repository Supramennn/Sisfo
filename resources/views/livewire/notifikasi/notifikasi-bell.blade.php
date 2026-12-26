@use('App\Support\Format')

<div class="relative" x-data="{ open: false }" @keydown.escape.window="open = false" @click.outside="open = false" wire:poll.60s>
    <button type="button" @click="open = !open" :aria-expanded="open.toString()" aria-controls="panel-notifikasi"
            class="relative inline-flex min-h-11 min-w-11 items-center justify-center rounded-md border border-muted bg-surface text-ink hover:bg-surface-alt focus-visible:outline-ink"
            aria-label="Notifikasi, {{ $jumlahBelumDibaca }} belum dibaca" title="Notifikasi">
        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" />
        </svg>
        <span class="sr-only">Notifikasi</span>
        @if($jumlahBelumDibaca > 0)
            <span class="absolute -right-1 -top-1 inline-flex min-w-5 justify-center rounded-full bg-accent px-1.5 py-0.5 text-[11px] font-semibold leading-none text-white" aria-hidden="true">
                {{ $jumlahBelumDibaca > 99 ? '99+' : $jumlahBelumDibaca }}
            </span>
        @endif
    </button>

    <div x-show="open" x-cloak id="panel-notifikasi" role="region" aria-label="Daftar notifikasi"
         class="absolute right-0 z-50 mt-2 w-80 sm:w-96 max-w-[calc(100vw-2rem)] overflow-hidden rounded-xl border border-border bg-surface shadow-lg">
        <div class="flex items-center justify-between gap-2 border-b border-border px-4 py-3">
            <p class="text-sm font-semibold text-ink">Notifikasi</p>
            @if($jumlahBelumDibaca > 0)
                <button type="button" wire:click="tandaiSemuaDibaca"
                        class="min-h-8 px-1 text-xs font-semibold text-accent hover:underline">
                    Tandai semua dibaca
                </button>
            @endif
        </div>

        @if($notifikasi->isEmpty())
            <p class="px-4 py-6 text-center text-sm text-muted">Belum ada notifikasi.</p>
        @else
            <ul class="max-h-96 divide-y divide-border overflow-y-auto">
                @foreach($notifikasi as $item)
                    @php
                        $data = $item->data;
                        $url = is_string($data['url'] ?? null) ? $data['url'] : null;
                        if (! is_string($url) || ! str_starts_with($url, '/') || str_starts_with($url, '//')) {
                            $url = null;
                        }
                        $judul = (string) ($data['judul'] ?? 'Notifikasi');
                    @endphp
                    <li class="px-4 py-3 {{ $item->read_at === null ? 'bg-[#F7F9FC]' : '' }}" wire:key="notifikasi-{{ $item->id }}">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                @if($url)
                                    <a href="{{ $url }}" wire:click.prevent="buka('{{ $item->id }}')"
                                       class="block text-sm font-semibold text-ink hover:text-accent">{{ $judul }}</a>
                                @else
                                    <p class="text-sm font-semibold text-ink">{{ $judul }}</p>
                                @endif
                                <p class="mt-1 break-words text-sm text-muted">{{ $data['pesan'] ?? '' }}</p>
                                <p class="mt-1 text-xs text-muted">{{ Format::tanggal($item->created_at) }} {{ $item->created_at?->format('H:i') }}</p>
                            </div>
                            @if($item->read_at === null)
                                <button type="button" wire:click="tandaiDibaca('{{ $item->id }}')"
                                        class="min-h-8 shrink-0 px-1 text-xs font-semibold text-accent hover:underline"
                                        aria-label="Tandai {{ $judul }} sudah dibaca">
                                    Tandai dibaca
                                </button>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
