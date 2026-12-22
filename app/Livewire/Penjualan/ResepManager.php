<?php

namespace App\Livewire\Penjualan;

use App\Enums\JenisMenu;
use App\Livewire\Concerns\PaginasiSenju;
use App\Models\Item;
use App\Models\Menu;
use App\Services\RecipeService;
use App\Support\Desimal;
use DomainException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class ResepManager extends Component
{
    use PaginasiSenju, WithPagination;

    public bool $formMenuOpen = false;

    public ?int $editingMenuId = null;

    public string $nama = '';

    public string $jenis = '';

    public string $harga_jual = '';

    public bool $aktif = true;

    public ?int $resepMenuId = null;

    /**
     * @var array<int, array{id_item: string, qty_bersih: string, yield_persen: string}>
     */
    public array $lines = [];

    public function mount(): void
    {
        Gate::authorize('viewAny', Menu::class);
    }

    public function bukaFormMenu(): void
    {
        Gate::authorize('create', Menu::class);

        $this->resetFormMenu();
        $this->jenis = JenisMenu::ALA_CARTE->value;
        $this->formMenuOpen = true;
    }

    public function editMenu(int $id): void
    {
        $menu = Menu::query()->findOrFail($id);
        Gate::authorize('update', $menu);

        $this->resetFormMenu();
        $this->editingMenuId = $menu->id_menu;
        $this->nama = $menu->nama;
        $this->jenis = $menu->jenis->value;
        $this->harga_jual = $this->teksQty((string) $menu->harga_jual);
        $this->aktif = $menu->aktif;
        $this->formMenuOpen = true;
    }

    public function batalMenu(): void
    {
        $this->resetFormMenu();
    }

    public function simpanMenu(RecipeService $service): void
    {
        $menu = $this->editingMenuId ? Menu::query()->findOrFail($this->editingMenuId) : null;
        Gate::authorize($menu ? 'update' : 'create', $menu ?? Menu::class);

        $this->validate([
            'nama' => ['required', 'string', 'max:120'],
            'jenis' => ['required', Rule::enum(JenisMenu::class)],
            'harga_jual' => ['required', 'regex:/^\d{1,16}(\.\d{1,2})?$/'],
            'aktif' => ['boolean'],
        ], [
            'nama.required' => 'Nama menu wajib diisi.',
            'nama.max' => 'Nama menu maksimal 120 karakter.',
            'jenis.required' => 'Jenis menu wajib dipilih.',
            'jenis.enum' => 'Jenis menu tidak valid.',
            'harga_jual.required' => 'Harga jual wajib diisi.',
            'harga_jual.regex' => 'Harga jual harus angka positif, maksimal 2 desimal, gunakan titik.',
        ]);

        try {
            $service->simpanMenu([
                'nama' => $this->nama,
                'jenis' => $this->jenis,
                'harga_jual' => $this->harga_jual,
                'aktif' => $this->aktif,
            ], $menu);

            session()->flash('status', $menu ? 'Menu berhasil diperbarui.' : 'Menu berhasil ditambahkan.');
            $this->resetFormMenu();
        } catch (InvalidArgumentException $e) {
            $this->addError('menu', $e->getMessage());
        }
    }

    public function bukaResep(int $id): void
    {
        $menu = Menu::query()->with('recipes.item')->findOrFail($id);
        Gate::authorize('view', $menu);

        $this->formMenuOpen = false;
        $this->resepMenuId = $menu->id_menu;
        $this->muatResep($menu);
        $this->resetValidation();
    }

    public function tutupResep(): void
    {
        $this->resepMenuId = null;
        $this->lines = [];
        $this->resetValidation();
    }

    public function tambahBaris(): void
    {
        $this->lines[] = ['id_item' => '', 'qty_bersih' => '', 'yield_persen' => '100'];
    }

    public function hapusBaris(int $index): void
    {
        if (! array_key_exists($index, $this->lines)) {
            return;
        }

        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
    }

    public function simpanResep(RecipeService $service): void
    {
        if (! $this->resepMenuId) {
            return;
        }

        $menu = Menu::query()->findOrFail($this->resepMenuId);
        Gate::authorize('update', $menu);

        if ($this->lines === []) {
            $this->addError('resep', 'Resep minimal berisi satu bahan.');

            return;
        }

        $rules = [];
        $messages = [];
        foreach ($this->lines as $index => $line) {
            $rules["lines.{$index}.id_item"] = [
                'required', 'integer', 'distinct',
                Rule::exists('items', 'id_item')->whereNull('deleted_at')->where('aktif', true),
            ];
            $rules["lines.{$index}.qty_bersih"] = ['required', 'regex:/^\d{1,9}(\.\d{1,3})?$/'];
            $rules["lines.{$index}.yield_persen"] = ['required', 'regex:/^\d{1,3}(\.\d{1,2})?$/'];
            $messages["lines.{$index}.id_item.required"] = 'Bahan wajib dipilih.';
            $messages["lines.{$index}.id_item.distinct"] = 'Bahan yang sama tidak boleh dipilih lebih dari sekali.';
            $messages["lines.{$index}.id_item.exists"] = 'Bahan tidak ditemukan atau tidak aktif.';
            $messages["lines.{$index}.qty_bersih.required"] = 'Qty bersih wajib diisi.';
            $messages["lines.{$index}.qty_bersih.regex"] = 'Qty bersih harus angka positif, maksimal 3 desimal, gunakan titik.';
            $messages["lines.{$index}.yield_persen.required"] = 'Yield wajib diisi.';
            $messages["lines.{$index}.yield_persen.regex"] = 'Yield harus angka positif, maksimal 2 desimal, gunakan titik.';
        }

        $this->validate($rules, $messages);

        $adaKesalahan = false;

        foreach ($this->lines as $index => $line) {
            try {
                $qty = Desimal::normalisasi((string) $line['qty_bersih'], 'Qty bersih', 3);
                if (bccomp($qty, '0', 3) !== 1) {
                    throw new InvalidArgumentException('Qty bersih harus lebih dari 0.');
                }
            } catch (InvalidArgumentException $e) {
                $this->addError("lines.{$index}.qty_bersih", $e->getMessage());
                $adaKesalahan = true;
            }

            try {
                $yield = Desimal::normalisasi((string) $line['yield_persen'], 'Yield', 2);
                if (bccomp($yield, '0', 2) !== 1 || bccomp($yield, '100', 2) === 1) {
                    throw new InvalidArgumentException('Yield harus lebih dari 0 dan maksimal 100%.');
                }
            } catch (InvalidArgumentException $e) {
                $this->addError("lines.{$index}.yield_persen", $e->getMessage());
                $adaKesalahan = true;
            }
        }

        if ($adaKesalahan) {
            return;
        }

        try {
            $items = array_map(fn (array $line) => [
                'id_item' => (int) $line['id_item'],
                'qty_bersih' => (string) $line['qty_bersih'],
                'yield_persen' => (string) $line['yield_persen'],
            ], $this->lines);

            $service->simpanResep($menu, $items);
            session()->flash('status', "Resep {$menu->nama} tersimpan.");
            $this->muatResep($menu->fresh(['recipes.item']));
        } catch (DomainException|InvalidArgumentException $e) {
            $this->addError('resep', $e->getMessage());
        }
    }

    private function muatResep(Menu $menu): void
    {
        $this->lines = [];

        foreach ($menu->recipes->sortBy('id_recipe') as $recipe) {
            $this->lines[] = [
                'id_item' => (string) $recipe->id_item,
                'qty_bersih' => $this->teksQty((string) $recipe->qty_bersih),
                'yield_persen' => $this->teksQty((string) $recipe->yield_persen),
            ];
        }
    }

    private function resetFormMenu(): void
    {
        $this->reset(['formMenuOpen', 'editingMenuId', 'nama', 'jenis', 'harga_jual', 'aktif']);
        $this->resetValidation();
    }

    private function teksQty(string $qty): string
    {
        $rapi = str_contains($qty, '.') ? rtrim(rtrim($qty, '0'), '.') : $qty;

        return $rapi === '' || $rapi === '-' ? '0' : $rapi;
    }

    public function render()
    {
        $service = app(RecipeService::class);
        $itemsOptions = Item::query()->where('aktif', true)->orderBy('nama')->get();
        $itemMap = $itemsOptions->keyBy('id_item');
        $menus = Menu::query()->with('recipes.item')->orderBy('nama')->paginate(25);

        $rincianPerMenu = [];
        foreach ($menus as $menu) {
            $rincianPerMenu[$menu->id_menu] = $service->rincianMenu($menu);
        }

        $detailMenu = null;
        $preview = [];
        $totalPreview = '0.00';

        if ($this->resepMenuId) {
            $detailMenu = Menu::query()->with('recipes.item')->find($this->resepMenuId);

            if (! $detailMenu) {
                $this->resepMenuId = null;
                $this->lines = [];
            }
        }

        if ($detailMenu) {
            foreach ($this->lines as $index => $line) {
                $idItem = (int) ($line['id_item'] ?? 0);
                $item = $itemMap->get($idItem);

                if (! $item) {
                    $preview[$index] = null;

                    continue;
                }

                try {
                    $hasil = $service->biayaBahan($item, (string) $line['qty_bersih'], (string) $line['yield_persen']);
                    $preview[$index] = $hasil;
                    $totalPreview = bcadd($totalPreview, $hasil['biaya'], 2);
                } catch (InvalidArgumentException) {
                    $preview[$index] = null;
                }
            }
        }

        return view('livewire.penjualan.resep-manager', [
            'menus' => $menus,
            'rincianPerMenu' => $rincianPerMenu,
            'detailMenu' => $detailMenu,
            'itemsOptions' => $itemsOptions,
            'itemMap' => $itemMap,
            'jenisOptions' => JenisMenu::cases(),
            'preview' => $preview,
            'totalPreview' => $totalPreview,
        ]);
    }
}
