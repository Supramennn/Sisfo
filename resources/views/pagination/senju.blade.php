@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Navigasi halaman" class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-muted">
            @if ($paginator->firstItem())
                Menampilkan {{ $paginator->firstItem() }} sampai {{ $paginator->lastItem() }} dari {{ $paginator->total() }} data
            @else
                {{ $paginator->total() }} data
            @endif
        </p>

        <div class="flex flex-wrap items-center gap-2">
            @if ($paginator->onFirstPage())
                <span class="btn-secondary px-3 pointer-events-none opacity-50" aria-disabled="true">Sebelumnya</span>
            @else
                <button type="button" wire:click="previousPage('{{ $paginator->getPageName() }}')" wire:loading.attr="disabled"
                        class="btn-secondary px-3" aria-label="Halaman sebelumnya">Sebelumnya</button>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="min-h-11 min-w-11 inline-flex items-center justify-center text-sm text-muted" aria-hidden="true">{{ $element }}</span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span aria-current="page" class="min-h-11 min-w-11 inline-flex items-center justify-center rounded-md bg-ink text-white text-sm font-semibold">{{ $page }}</span>
                        @else
                            <button type="button" wire:click="gotoPage({{ $page }}, '{{ $paginator->getPageName() }}')" wire:loading.attr="disabled"
                                    class="min-h-11 min-w-11 inline-flex items-center justify-center rounded-md border border-muted text-ink text-sm font-semibold hover:bg-surface-alt cursor-pointer"
                                    aria-label="Ke halaman {{ $page }}">{{ $page }}</button>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <button type="button" wire:click="nextPage('{{ $paginator->getPageName() }}')" wire:loading.attr="disabled"
                        class="btn-secondary px-3" aria-label="Halaman berikutnya">Berikutnya</button>
            @else
                <span class="btn-secondary px-3 pointer-events-none opacity-50" aria-disabled="true">Berikutnya</span>
            @endif
        </div>
    </nav>
@endif
