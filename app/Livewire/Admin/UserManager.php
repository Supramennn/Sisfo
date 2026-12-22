<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\PaginasiSenju;
use App\Models\Role;
use App\Models\User;
use App\Services\UserService;
use DomainException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class UserManager extends Component
{
    use PaginasiSenju, WithPagination;

    public string $search = '';

    public bool $formOpen = false;

    public ?int $editingId = null;

    public string $nama = '';

    public string $username = '';

    public string $id_role = '';

    public string $password = '';

    public string $password_confirmation = '';

    public bool $aktif = true;

    public function mount(): void
    {
        Gate::authorize('viewAny', User::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function bukaForm(): void
    {
        Gate::authorize('create', User::class);
        $this->resetForm();
        $this->formOpen = true;
    }

    public function edit(int $id): void
    {
        $user = User::query()->findOrFail($id);
        Gate::authorize('update', $user);

        $this->editingId = $user->id_user;
        $this->nama = $user->nama;
        $this->username = $user->username;
        $this->id_role = (string) $user->id_role;
        $this->aktif = $user->aktif;
        $this->password = '';
        $this->password_confirmation = '';
        $this->formOpen = true;
    }

    public function simpan(UserService $service): void
    {
        $user = $this->editingId ? User::query()->findOrFail($this->editingId) : null;
        Gate::authorize($user ? 'update' : 'create', $user ?? User::class);

        $passwordRules = $this->editingId
            ? ['nullable', 'string', 'max:255', Password::defaults(), 'confirmed']
            : ['required', 'string', 'max:255', Password::defaults(), 'confirmed'];

        $this->validate([
            'nama' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('users', 'username')->ignore($this->editingId, 'id_user')],
            'id_role' => ['required', 'integer', Rule::exists('roles', 'id_role')],
            'password' => $passwordRules,
            'aktif' => ['boolean'],
        ]);

        if ($user && $user->is(auth()->user()) && ! $this->aktif) {
            $this->addError('aktif', 'Anda tidak dapat menonaktifkan akun sendiri.');

            return;
        }

        $data = [
            'nama' => $this->nama,
            'username' => $this->username,
            'id_role' => (int) $this->id_role,
            'aktif' => $this->aktif,
            'password' => $this->password,
        ];

        if ($user) {
            $service->ubahUser($user, $data);
            session()->flash('status', 'Pengguna berhasil diperbarui.');
        } else {
            $service->buatUser($data);
            session()->flash('status', 'Pengguna berhasil ditambahkan.');
        }

        $this->resetForm();
    }

    public function toggleAktif(int $id, UserService $service): void
    {
        $user = User::query()->findOrFail($id);
        Gate::authorize('update', $user);

        try {
            $service->ubahAktif($user, ! $user->aktif, auth()->user());
            session()->flash('status', $user->aktif ? 'Pengguna diaktifkan.' : 'Pengguna dinonaktifkan.');
        } catch (DomainException $e) {
            $this->addError('akun', $e->getMessage());
        }
    }

    public function batal(): void
    {
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'nama', 'username', 'id_role', 'password', 'password_confirmation', 'aktif', 'formOpen']);
        $this->resetValidation();
    }

    public function render()
    {
        $users = User::query()
            ->with('role')
            ->when($this->search !== '', fn ($q) => $q->where(function ($sub) {
                $sub->where('nama', 'like', '%'.$this->search.'%')
                    ->orWhere('username', 'like', '%'.$this->search.'%');
            }))
            ->orderBy('nama')
            ->paginate(25);

        return view('livewire.admin.user-manager', [
            'users' => $users,
            'roles' => Role::query()->orderBy('nama_role')->get(),
        ]);
    }
}
