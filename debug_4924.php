<?php
require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

$at = \App\Models\AcidTesting::where('lot_number', '4924')->first();
if ($at) {
    echo "AcidTesting ID: {$at->id}\n";
    echo "lot_number: {$at->lot_number}\n";
    echo "net_avg_acid_pct: " . var_export($at->net_avg_acid_pct, true) . "\n";
    echo "status: {$at->status}\n";
    echo "is_active: {$at->is_active}\n";
    foreach ($at->details as $d) {
        echo "Detail: id={$d->id}, ulab_type=" . var_export($d->ulab_type, true) . ", remarks='{$d->remarks}', net={$d->net_weight}, init={$d->initial_weight}, drained={$d->drained_weight}, diff={$d->weight_difference}, acid_pct={$d->avg_acid_pct}, is_active={$d->is_active}\n";
    }
} else {
    echo "Lot 4924 not found.\n";
}

