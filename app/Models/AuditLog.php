<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

// Append-only: rows are written by the Audited trait and never edited.
// Deliberately NOT company-scoped by trait; the Audit page filters by
// company itself.
class AuditLog extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $fillable = [
        'company_id', 'user_id', 'event', 'auditable_type', 'auditable_id', 'summary', 'changes', 'ip',
    ];

    protected $casts = ['changes' => 'array', 'created_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
