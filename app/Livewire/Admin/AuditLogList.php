<?php

namespace App\Livewire\Admin;

use App\Enums\AksiAudit;
use App\Livewire\Concerns\PaginasiSenju;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class AuditLogList extends Component
{
    use PaginasiSenju, WithPagination;

    public string $userId = '';

    public string $tabel = '';

    public string $aksi = '';

    public string $dari = '';

    public string $sampai = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', AuditLog::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['dari', 'sampai'], true)) {
            $this->validateOnly($property, [
                'dari' => ['nullable', 'date'],
                'sampai' => ['nullable', 'date'],
            ]);
        }

        if (in_array($property, ['userId', 'tabel', 'aksi', 'dari', 'sampai'], true)) {
            $this->resetPage();
        }
    }

    public function resetFilter(): void
    {
        $this->reset(['userId', 'tabel', 'aksi', 'dari', 'sampai']);
        $this->resetPage();
    }

    public function render()
    {
        $logs = AuditLog::query()
            ->with('user')
            ->when($this->userId !== '', fn ($q) => $q->where('id_user', (int) $this->userId))
            ->when($this->tabel !== '', fn ($q) => $q->where('tabel', $this->tabel))
            ->when($this->aksi !== '', fn ($q) => $q->where('aksi', $this->aksi))
            ->when($this->dari !== '', fn ($q) => $q->whereDate('waktu', '>=', $this->dari))
            ->when($this->sampai !== '', fn ($q) => $q->whereDate('waktu', '<=', $this->sampai))
            ->orderByDesc('waktu')
            ->orderByDesc('id_log')
            ->paginate(25);

        return view('livewire.admin.audit-log-list', [
            'logs' => $logs,
            'users' => User::query()->orderBy('nama')->get(['id_user', 'nama']),
            'tabelOptions' => AuditLog::query()->distinct()->orderBy('tabel')->pluck('tabel'),
            'aksiOptions' => AksiAudit::cases(),
        ]);
    }
}
