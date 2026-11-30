<?php

namespace App\Console\Commands;

use App\Actions\Cms\SyncCompanyProfilesFromSheet;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cms:sync-company-profiles {--dry-run : Tampilkan ringkasan sinkronisasi tanpa mengubah database}')]
#[Description('Sinkronkan data profil perusahaan dari spreadsheet Google Form ke database CMS')]
class SyncCompanyProfiles extends Command
{
    public function handle(SyncCompanyProfilesFromSheet $sync): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $summary = $sync->sync($dryRun);

        if ($summary === []) {
            $this->warn('Tidak ada perusahaan sasaran ditemukan di database.');

            return self::FAILURE;
        }

        $prefix = $dryRun ? '[DRY-RUN] ' : '';
        foreach ($summary as $item) {
            $this->line(sprintf(
                '%s%s (%s): %d produk, %d keunggulan, %d proses, %d klien, %d kapasitas',
                $prefix,
                $item['name'],
                $item['slug'],
                $item['products'],
                $item['pillars'],
                $item['process_steps'],
                $item['clients'],
                $item['capacity']
            ));
        }

        $this->info($dryRun
            ? 'Pemeriksaan selesai tanpa perubahan database.'
            : count($summary).' perusahaan berhasil disinkronkan dari data spreadsheet.');

        return self::SUCCESS;
    }
}
