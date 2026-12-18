<?php

namespace App\Console\Commands;

use App\Support\Admin\ModelCatalogue;
use Illuminate\Console\Command;

/** V1.41 AM-004: creates a catalogue entry for every configured model (admin edits are never overwritten). No network call. */
class CatalogueSync extends Command
{
    protected $signature = 'cgstudio:catalogue-sync';

    protected $description = 'Create missing model catalogue entries from the configuration';

    public function handle(): int
    {
        $n = ModelCatalogue::sync();
        $this->info("{$n} catalogue entr".($n === 1 ? 'y' : 'ies').' created.');

        return self::SUCCESS;
    }
}
