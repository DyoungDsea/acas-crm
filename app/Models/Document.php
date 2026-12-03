<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

// Merge with your existing Document model if it has extra methods.
class Document extends Model
{
    use Audited, BelongsToCompany, HasUlids;

    public const CATEGORIES = [
        'quotation' => 'Quotation',
        'invoice' => 'Invoice',
        'contract' => 'Contract / agreement',
        'id' => 'ID / KYC',
        'site' => 'Site / survey',
        'delivery' => 'Delivery / waybill',
        'report' => 'Report',
        'other' => 'Other',
    ];

    protected $fillable = [
        'company_id',
        'documentable_type',
        'documentable_id',
        'file_path',
        'original_name',
        'uploaded_by',
        'category',
        'mime_type',
        'size',
        'note',
    ];

    public function documentable()
    {
        return $this->morphTo();
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst((string) $this->category);
    }

    public function humanSize(): string
    {
        $b = (int) $this->size;

        return $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : max(1, round($b / 1024)) . ' KB';
    }
}
