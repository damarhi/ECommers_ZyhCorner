<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class PeriksaPengisianDetailPesanan extends Command
{
    protected $signature = 'orders:check-detail-backfill';

    protected $description = 'Validate historical order items before migrating them';

    public function handle(): int
    {
        if (! Schema::hasColumn('pesanans', 'items')) {
            $this->error('The legacy items column is unavailable.');

            return self::FAILURE;
        }

        $migration = require database_path('migrations/2026_12_04_000002_backfill_detail_pesanan.php');
        try {
            $migration->backfill(true);
        } catch (\RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->info('Historical order items validated; no data changed.');

        return self::SUCCESS;
    }
}
