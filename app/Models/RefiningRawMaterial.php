<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class RefiningRawMaterial extends Model
{
    protected $table = 'refining_raw_materials';
    protected $fillable = [
        'refining_batch_id',
        'raw_material_id',
        'ref_batch_id',
        'ref_batch_no',
        'qty',
        'smelting_batch_id',
        'smelting_batch_no',
        'is_active',
        'status',
        'created_by',
        'updated_by',
    ];
    public function material(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Material::class, 'raw_material_id');
    }

    public function refBatch(): BelongsTo
    {
        return $this->belongsTo(\App\Models\RefiningBatch::class, 'ref_batch_id');
    }
}