<?php

declare(strict_types=1);

namespace Config;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Attribute\AsCommand;

/** For the owner who removes the extension for good: takes away what it kept. The files of the servers stay as they are. */
#[AsCommand('config:forget')]
final class ForgetCommand extends Command
{
    protected $signature = 'config:forget {--force : Do not ask}';

    protected $description = 'Delete the saved versions and your own game descriptions. Do this right before you remove Config.';

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('Nobody can go back to an earlier version of a file after this. Go on?')) {
            return self::FAILURE;
        }
        Schema::dropIfExists('config_versions');
        Schema::dropIfExists('config_games');
        DB::table('migrations')->where('migration', '2026_12_23_010000_create_config_tables')->delete();
        $this->info('Done. Now remove the extension.');

        return self::SUCCESS;
    }
}
