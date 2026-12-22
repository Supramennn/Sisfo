<?php

namespace App\Observers;

use App\Enums\AksiAudit;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditObserver
{
    private const SENSITIVE = ['password_hash', 'password', 'remember_token', 'token'];

    public function created(Model $model): void
    {
        $this->write($model, AksiAudit::CREATE, null, $this->sanitize($model->getAttributes()));
    }

    public function updated(Model $model): void
    {
        $old = [];
        $new = [];

        foreach (array_keys($model->getChanges()) as $key) {
            if ($key === 'updated_at' || in_array($key, self::SENSITIVE, true)) {
                continue;
            }

            $old[$key] = $model->getRawOriginal($key);
            $new[$key] = $model->getAttributes()[$key] ?? null;
        }

        if ($new !== []) {
            $this->write($model, AksiAudit::UPDATE, $old, $new);
        }
    }

    public function deleted(Model $model): void
    {
        $values = $model->getOriginal() ?: $model->getAttributes();
        $this->write($model, AksiAudit::DELETE, $this->sanitize($values), null);
    }

    /**
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>|null
     */
    private function sanitize(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        foreach (self::SENSITIVE as $key) {
            unset($values[$key]);
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    private function write(Model $model, AksiAudit $aksi, ?array $old, ?array $new): void
    {
        if ($old === null && $new === null) {
            return;
        }

        AuditLog::create([
            'id_user' => Auth::id(),
            'tabel' => $model->getTable(),
            'id_record' => $model->getKey(),
            'aksi' => $aksi->value,
            'nilai_lama' => $old,
            'nilai_baru' => $new,
            'waktu' => now(),
        ]);
    }
}
